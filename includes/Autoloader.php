<?php

declare(strict_types=1);

namespace BlackTartan\FanVote;

defined('ABSPATH') || exit;

/**
 * Maps BlackTartan\FanVote\* onto includes/, so the plugin runs without Composer.
 */
final class Autoloader
{
    public static function register(): void
    {
        spl_autoload_register([self::class, 'load']);
    }

    public static function load(string $class): void
    {
        $prefix = __NAMESPACE__ . '\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $base = defined('BT_FAN_VOTE_DIR') ? BT_FAN_VOTE_DIR : dirname(__DIR__) . '/';
        $path = $base . 'includes/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($path)) {
            require $path;
        }
    }
}
