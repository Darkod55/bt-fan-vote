<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Http;

defined('ABSPATH') || exit;

/**
 * Stores a keyed hash of the caller IP, not the address itself.
 *
 * REMOTE_ADDR is the only automatic source. A reverse proxy can pass the
 * real client through the `bt_fan_vote_client_ip` filter.
 */
final class IpHasher
{
    public function clientIp(): string
    {
        $ip = '';
        if (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('bt_fan_vote_client_ip', $ip);
            if (is_string($filtered)) {
                $ip = $filtered;
            }
        }

        return substr($ip, 0, 200);
    }

    public function hash(string $ip): string
    {
        $salt = function_exists('wp_salt') ? (string) wp_salt('auth') : 'bt-fan-vote';

        return hash_hmac('sha256', $ip, $salt);
    }
}
