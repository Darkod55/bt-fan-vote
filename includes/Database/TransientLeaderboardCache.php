<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\LeaderboardCache;

defined('ABSPATH') || exit;

/**
 * Five-minute safety net for the one campaign leaderboard.
 * A vote or nomination deletes the transient immediately.
 */
final class TransientLeaderboardCache implements LeaderboardCache
{
    private const KEY = 'bt_fv_lb';

    public function get(): ?array
    {
        if (!function_exists('get_transient')) {
            return null;
        }
        $value = get_transient(self::KEY);

        return is_array($value) ? $value : null;
    }

    public function put(array $rows): void
    {
        if (!function_exists('set_transient')) {
            return;
        }
        $ttl = defined('MINUTE_IN_SECONDS') ? 5 * MINUTE_IN_SECONDS : 300;
        set_transient(self::KEY, $rows, $ttl);
    }

    public function invalidate(): void
    {
        if (!function_exists('delete_transient')) {
            return;
        }
        delete_transient(self::KEY);
    }
}
