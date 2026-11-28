<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * Uses WordPress is_email() when the plugin is loaded inside WordPress.
 */
final class BuiltinSyntaxChecker implements SyntaxChecker
{
    public function isValid(string $email): bool
    {
        if (function_exists('is_email')) {
            return (bool) is_email($email);
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
