<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

defined('ABSPATH') || exit;

/**
 * Prefixed table names. The suffix is a fixed allow-list, never request input.
 */
final class TableNames
{
    public function __construct(private string $prefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw new \InvalidArgumentException('Unsafe table prefix.');
        }
    }

    public function voters(): string
    {
        return $this->prefix . 'bt_fan_voters';
    }

    public function votes(): string
    {
        return $this->prefix . 'bt_fan_votes';
    }

    public function artists(): string
    {
        return $this->prefix . 'bt_fan_artists';
    }

    public function loginTokens(): string
    {
        return $this->prefix . 'bt_fan_login_tokens';
    }
}
