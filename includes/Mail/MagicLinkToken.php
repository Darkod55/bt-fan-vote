<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Random single-use login token. Only the SHA-256 hash is stored.
 */
final class MagicLinkToken
{
    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function matches(string $token, string $storedHash): bool
    {
        return hash_equals($storedHash, self::hash($token));
    }
}
