<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Hourly send timestamps in a transient. The key is a hash, not the email.
 */
final class TransientSendLog implements SendLog
{
    public function __construct(private string $prefix)
    {
    }

    public function timestamps(string $bucket): array
    {
        if (!function_exists('get_transient')) {
            return [];
        }
        $value = get_transient($this->key($bucket));
        if (!is_array($value)) {
            return [];
        }

        $stamps = [];
        foreach ($value as $stamp) {
            if (is_int($stamp)) {
                $stamps[] = $stamp;
            } elseif (is_string($stamp) && ctype_digit($stamp)) {
                $stamps[] = (int) $stamp;
            }
        }

        return $stamps;
    }

    public function record(string $bucket, int $now): void
    {
        if (!function_exists('set_transient')) {
            return;
        }
        $stamps = $this->timestamps($bucket);
        $stamps[] = $now;
        $ttl = defined('HOUR_IN_SECONDS') ? (int) HOUR_IN_SECONDS : 3600;
        set_transient($this->key($bucket), $stamps, $ttl);
    }

    private function key(string $bucket): string
    {
        return $this->prefix . substr($bucket, 0, 32);
    }
}
