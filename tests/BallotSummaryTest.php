<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Voting\BallotSummary;
use PHPUnit\Framework\TestCase;

final class BallotSummaryTest extends TestCase
{
    public function test_groups_by_artist_orders_by_count_then_recency_and_hides_names(): void
    {
        $rows = (new BallotSummary())->group([
            [
                'artist_id' => 1,
                'name' => 'Biffy Clyro',
                'hidden' => false,
                'is_nomination' => false,
                'created_at' => '2026-06-01 10:00:00',
            ],
            [
                'artist_id' => 2,
                'name' => 'Paolo Nutini',
                'hidden' => false,
                'is_nomination' => false,
                'created_at' => '2026-06-01 11:00:00',
            ],
            [
                'artist_id' => 2,
                'name' => 'Paolo Nutini',
                'hidden' => false,
                'is_nomination' => false,
                'created_at' => '2026-06-01 12:00:00',
            ],
            [
                'artist_id' => 1,
                'name' => 'Biffy Clyro',
                'hidden' => false,
                'is_nomination' => true,
                'created_at' => '2026-06-01 09:00:00',
            ],
            [
                'artist_id' => 3,
                'name' => 'Secret Act',
                'hidden' => true,
                'is_nomination' => true,
                'created_at' => '2026-06-01 13:00:00',
            ],
        ]);

        $this->assertSame([2, 1, 3], array_column($rows, 'artist_id'));
        $this->assertSame('Paolo Nutini', $rows[0]['name']);
        $this->assertSame(2, $rows[0]['votes']);
        $this->assertFalse($rows[0]['nominated']);
        $this->assertSame('Biffy Clyro', $rows[1]['name']);
        $this->assertSame(2, $rows[1]['votes']);
        $this->assertTrue($rows[1]['nominated']);
        $this->assertSame('', $rows[2]['name']);
        $this->assertTrue($rows[2]['hidden']);
        $this->assertTrue($rows[2]['nominated']);
        $this->assertSame(1, $rows[2]['votes']);
    }

    public function test_tie_on_count_uses_the_newest_ballot(): void
    {
        $rows = (new BallotSummary())->group([
            [
                'artist_id' => 1,
                'name' => 'Older',
                'hidden' => false,
                'is_nomination' => false,
                'created_at' => '2026-06-01 10:00:00',
            ],
            [
                'artist_id' => 2,
                'name' => 'Newer',
                'hidden' => false,
                'is_nomination' => false,
                'created_at' => '2026-06-01 12:00:00',
            ],
        ]);

        $this->assertSame(['Newer', 'Older'], array_column($rows, 'name'));
    }

    public function test_empty_history_is_an_empty_list(): void
    {
        $this->assertSame([], (new BallotSummary())->group([]));
    }
}
