<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * Per-IP cap on brand-new emails. Returning voters do not come through here.
 *
 * Transients are not a perfect lock; a simultaneous burst can slip one extra
 * address through. The vote cap itself is enforced with a conditional UPDATE.
 */
final class TransientRateLimiter implements RateLimiter
{
    public function __construct(private int $limit = 5, private int $windowSeconds = 3600)
    {
    }

    public function allow(string $bucket): bool
    {
        if (!function_exists('get_transient') || !function_exists('set_transient')) {
            return true;
        }

        $key = 'bt_fv_rl_' . substr(hash('sha256', $bucket), 0, 32);
        $count = (int) get_transient($key);
        if ($count >= $this->limit) {
            return false;
        }

        set_transient($key, $count + 1, $this->windowSeconds);

        return true;
    }
}
