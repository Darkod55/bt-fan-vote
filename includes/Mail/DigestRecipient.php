<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Notification address. An empty or invalid setting falls back to the WP admin email.
 */
final class DigestRecipient
{
    public static function resolve(string $configured, string $adminEmail): string
    {
        if (self::valid($configured)) {
            return $configured;
        }
        if (self::valid($adminEmail)) {
            return $adminEmail;
        }

        return '';
    }

    public static function valid(string $email): bool
    {
        $email = trim($email);
        if ($email === '') {
            return false;
        }
        if (function_exists('is_email')) {
            return (bool) is_email($email);
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
