<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Next daily run in a timezone, and the date stamp that blocks a second send.
 */
final class DigestSchedule
{
    public static function normaliseTime(string $time): string
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time) !== 1) {
            return '20:00';
        }

        return $time;
    }

    public static function nextTimestamp(string $time, \DateTimeZone $zone, \DateTimeImmutable $now): int
    {
        $clock = self::normaliseTime($time);
        $localNow = $now->setTimezone($zone);
        $next = new \DateTimeImmutable($localNow->format('Y-m-d') . ' ' . $clock . ':00', $zone);
        if ($next <= $localNow) {
            $next = $next->modify('+1 day');
        }

        return $next->getTimestamp();
    }

    public static function alreadySent(string $lastSentDate, \DateTimeImmutable $now): bool
    {
        return $lastSentDate !== '' && $lastSentDate === $now->format('Y-m-d');
    }
}
