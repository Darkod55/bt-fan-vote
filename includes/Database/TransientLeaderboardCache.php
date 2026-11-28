<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Cities;
use BlackTartan\FanVote\Voting\LeaderboardCache;

defined('ABSPATH') || exit;

/**
 * Five-minute safety net. Votes and new nominations delete the transient immediately.
 */
final class TransientLeaderboardCache implements LeaderboardCache
{
    public function get(string $city): ?array
    {
        if (!function_exists('get_transient')) {
            return null;
        }
        $value = get_transient($this->key($city));

        return is_array($value) ? $value : null;
    }

    public function put(string $city, array $rows): void
    {
        if (!function_exists('set_transient')) {
            return;
        }
        $ttl = defined('MINUTE_IN_SECONDS') ? 5 * MINUTE_IN_SECONDS : 300;
        set_transient($this->key($city), $rows, $ttl);
    }

    public function invalidate(?string $city): void
    {
        if (!function_exists('delete_transient')) {
            return;
        }
        if ($city === null) {
            foreach (Cities::ALL as $known) {
                delete_transient($this->key($known));
            }

            return;
        }
        delete_transient($this->key($city));
    }

    private function key(string $city): string
    {
        return 'bt_fv_lb_' . md5($city);
    }
}
