<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Artists\Catalog;
use BlackTartan\FanVote\Tests\Support\MemoryLeaderboardCache;
use BlackTartan\FanVote\Voting\Artist;
use BlackTartan\FanVote\Voting\BallotSource;
use BlackTartan\FanVote\Voting\Leaderboard;
use PHPUnit\Framework\TestCase;

final class LeaderboardTest extends TestCase
{
    public function test_compose_sorts_counts_and_hides_moderated_artists(): void
    {
        require_once __DIR__ . '/Support/MemoryStores.php';

        $artists = [
            new Artist(1, 'Amy Macdonald', 'amy macdonald', 'Pop / Folk', 'published', 'seed', null),
            new Artist(2, 'Lewis Capaldi', 'lewis capaldi', 'Pop', 'published', 'seed', null),
            new Artist(3, 'Secret Act', 'secret act', 'Indie', 'hidden', 'nomination', 9),
            new Artist(4, 'Local Band', 'local band', 'Fan nomination', 'published', 'nomination', 9),
        ];
        $rows = (new Leaderboard())->compose($artists, [1 => 2, 2 => 5, 3 => 100, 4 => 0]);

        $this->assertSame(['Lewis Capaldi', 'Amy Macdonald', 'Local Band'], array_column($rows, 'name'));
        $this->assertSame([5, 2, 0], array_column($rows, 'votes'));
        $this->assertSame('nomination', $rows[2]['source']);
        $this->assertSame('Fan nomination', $rows[2]['genre']);
    }

    public function test_an_approved_nomination_opens_with_its_seed_votes(): void
    {
        $artist = new Artist(4, 'Local Band', 'local band', 'Fan nomination', 'published', 'nomination', 9, null, 5);
        $rows = (new Leaderboard())->compose([$artist], [4 => 2]);

        $this->assertSame(7, $rows[0]['votes']);
    }

    public function test_cache_serves_the_board_until_it_is_invalidated(): void
    {
        require_once __DIR__ . '/Support/MemoryStores.php';

        $source = new class implements BallotSource {
            public int $calls = 0;

            public function leaderboard(): array
            {
                $this->calls++;

                return [[
                    'id' => 1,
                    'name' => 'Biffy Clyro',
                    'genre' => 'Rock',
                    'votes' => $this->calls,
                    'source' => 'seed',
                ]];
            }
        };
        $cache = new MemoryLeaderboardCache();
        $leaderboard = new \BlackTartan\FanVote\Voting\CachedLeaderboard($source, $cache);

        $this->assertSame(1, $leaderboard->get()[0]['votes']);
        $this->assertSame(1, $leaderboard->get()[0]['votes']);
        $this->assertSame(1, $source->calls);

        $cache->invalidate();
        $this->assertSame(2, $leaderboard->get()[0]['votes']);
        $this->assertSame(2, $source->calls);
    }

    public function test_seed_catalog_matches_the_demo_lineup(): void
    {
        $this->assertSame(
            [
                ['name' => 'Biffy Clyro', 'genre' => 'Rock'],
                ['name' => 'Lewis Capaldi', 'genre' => 'Pop'],
                ['name' => 'Paolo Nutini', 'genre' => 'Soul / Indie'],
                ['name' => 'Calvin Harris', 'genre' => 'Dance'],
                ['name' => 'The Snuts', 'genre' => 'Indie Rock'],
                ['name' => 'Amy Macdonald', 'genre' => 'Pop / Folk'],
            ],
            Catalog::definitions()
        );
    }
}
