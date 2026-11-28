<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Cron;

use BlackTartan\FanVote\Mail\DigestRunner;
use BlackTartan\FanVote\Mail\DigestSchedule;

defined('ABSPATH') || exit;

/**
 * One daily WP-Cron event for the pending-nomination digest.
 * WP-Cron runs on page visits, so a quiet site will not hit the clock.
 */
final class DigestCron
{
    public const HOOK = 'bt_fan_vote_pending_digest';

    public static function hooks(): void
    {
        add_action(self::HOOK, [self::class, 'run']);
        add_action('init', [self::class, 'ensure']);
    }

    public static function run(): void
    {
        (new DigestRunner())->run();
    }

    public static function ensure(): void
    {
        if (!function_exists('wp_next_scheduled')) {
            return;
        }
        if (wp_next_scheduled(self::HOOK) === false) {
            self::reschedule();
        }
    }

    public static function reschedule(): void
    {
        if (!function_exists('wp_schedule_event') || !function_exists('wp_timezone')) {
            return;
        }
        self::clear();
        $settings = get_option('bt_fan_vote_settings', []);
        $time = is_array($settings) ? (string) ($settings['digest_time'] ?? '20:00') : '20:00';
        $zone = wp_timezone();
        $stamp = DigestSchedule::nextTimestamp($time, $zone, new \DateTimeImmutable('now', $zone));
        wp_schedule_event($stamp, 'daily', self::HOOK);
    }

    public static function clear(): void
    {
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::HOOK);
        }
    }
}
