<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Mail\DigestMessage;
use BlackTartan\FanVote\Mail\DigestRecipient;
use BlackTartan\FanVote\Mail\DigestSchedule;
use BlackTartan\FanVote\Mail\PendingDigest;
use PHPUnit\Framework\TestCase;

final class DigestTest extends TestCase
{
    public function test_the_next_run_uses_the_site_clock_and_rolls_to_tomorrow_after_the_hour(): void
    {
        $zone = new \DateTimeZone('Europe/Skopje');
        $before = new \DateTimeImmutable('2026-11-28 19:30:00', $zone);
        $today = (new \DateTimeImmutable('2026-11-28 20:00:00', $zone))->getTimestamp();
        $this->assertSame($today, DigestSchedule::nextTimestamp('20:00', $zone, $before));

        $after = new \DateTimeImmutable('2026-11-28 20:05:00', $zone);
        $tomorrow = (new \DateTimeImmutable('2026-11-29 20:00:00', $zone))->getTimestamp();
        $this->assertSame($tomorrow, DigestSchedule::nextTimestamp('20:00', $zone, $after));
        $this->assertSame('20:00', DigestSchedule::normaliseTime('25:99'));
        $this->assertTrue(DigestSchedule::alreadySent('2026-11-28', $before));
        $this->assertFalse(DigestSchedule::alreadySent('', $before));
    }

    public function test_an_empty_or_invalid_notification_address_falls_back_to_the_admin_email(): void
    {
        $this->assertSame('admin@example.com', DigestRecipient::resolve('', 'admin@example.com'));
        $this->assertSame('admin@example.com', DigestRecipient::resolve('not-an-email', 'admin@example.com'));
        $this->assertSame('desk@example.com', DigestRecipient::resolve('desk@example.com', 'admin@example.com'));
        $this->assertSame('', DigestRecipient::resolve('', 'also bad'));
    }

    public function test_an_empty_queue_sends_nothing_and_a_second_run_the_same_day_is_skipped(): void
    {
        $now = new \DateTimeImmutable('2026-11-28 20:00:00', new \DateTimeZone('Europe/Skopje'));
        $calls = 0;
        $send = static function () use (&$calls): bool {
            $calls++;

            return true;
        };
        $digest = new PendingDigest();

        $empty = $digest->decide([], 'desk@example.com', 'https://example.test/wp-admin/admin.php?page=bt-fan-vote', 'Black Tartan', '', $now, $send);
        $this->assertFalse($empty['send']);
        $this->assertSame(0, $calls);
        $this->assertFalse(DigestMessage::shouldSend([]));
        $this->assertSame('2026-11-28', $empty['lastSent']);

        $rows = [[
            'name' => 'Wet Leg',
            'votes' => 2,
            'submitted' => '2026-11-28 18:00',
        ]];
        $again = $digest->decide($rows, 'desk@example.com', 'https://example.test/wp-admin/admin.php?page=bt-fan-vote', 'Black Tartan', $empty['lastSent'], $now, $send);
        $this->assertFalse($again['send']);
        $this->assertSame(0, $calls);

        $first = $digest->decide($rows, 'desk@example.com', 'https://example.test/review', 'Black Tartan', '', $now, $send);
        $this->assertTrue($first['send']);
        $this->assertSame(1, $calls);
        $text = DigestMessage::text($rows, 'https://example.test/review', 'Black Tartan');
        $this->assertStringContainsString('Wet Leg', $text);
        $this->assertStringContainsString('2 votes', $text);
        $this->assertStringContainsString('https://example.test/review', $text);
    }
}
