<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Artists\ArtistNames;
use BlackTartan\FanVote\Cities;
use BlackTartan\FanVote\Database\VoteQueries;
use BlackTartan\FanVote\Tests\Support\MemoryArtistStore;
use BlackTartan\FanVote\Tests\Support\MemoryLeaderboardCache;
use BlackTartan\FanVote\Tests\Support\MemoryUnitOfWork;
use BlackTartan\FanVote\Tests\Support\MemoryVoteStore;
use BlackTartan\FanVote\Tests\Support\MemoryVoterStore;
use BlackTartan\FanVote\Voting\Artist;
use BlackTartan\FanVote\Voting\VoteService;
use BlackTartan\FanVote\Voting\Voter;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class VoteLimitTest extends TestCase
{
    private MemoryVoterStore $voters;

    private MemoryArtistStore $artists;

    private MemoryVoteStore $votes;

    private MemoryLeaderboardCache $cache;

    private VoteService $service;

    private Voter $voter;

    private Artist $artist;

    protected function setUp(): void
    {
        require_once __DIR__ . '/Support/MemoryStores.php';

        $this->voters = new MemoryVoterStore();
        $this->artists = new MemoryArtistStore();
        $this->votes = new MemoryVoteStore();
        $this->cache = new MemoryLeaderboardCache();
        $this->service = new VoteService(
            $this->voters,
            $this->artists,
            $this->votes,
            new MemoryUnitOfWork($this->voters, $this->artists, $this->votes),
            $this->cache,
            10
        );
        $this->voter = $this->voters->insert('fan@example.com', 'fan@example.com', true, 'ip');
        $this->artist = $this->artists->insert(
            'Biffy Clyro',
            ArtistNames::key('Biffy Clyro'),
            'Rock',
            'published',
            'seed',
            null
        );
    }

    public function test_ten_votes_are_shared_across_cities_and_the_eleventh_is_refused(): void
    {
        $cities = Cities::ALL;
        for ($i = 0; $i < 10; $i++) {
            $result = $this->service->cast($this->voter->id, $this->artist->id, $cities[$i % count($cities)]);
            $this->assertTrue($result->ok);
            $this->assertSame(9 - $i, $result->votesRemaining);
        }

        $eleventh = $this->service->cast($this->voter->id, $this->artist->id, 'Perth');

        $this->assertFalse($eleventh->ok);
        $this->assertSame('exhausted', $eleventh->code);
        $this->assertSame(0, $eleventh->votesRemaining);
        $this->assertSame(10, $this->voters->findById($this->voter->id)?->votesUsed);
        $this->assertCount(10, $this->votes->all());
        $this->assertSame('Aberdeen', $this->cache->invalidated[0]);
    }

    public function test_a_nomination_uses_one_vote_and_appears_with_one_vote_in_that_city_only(): void
    {
        for ($i = 0; $i < 9; $i++) {
            $this->assertTrue($this->service->cast($this->voter->id, $this->artist->id, 'Glasgow')->ok);
        }

        $created = $this->service->nominate($this->voter->id, '  Local Band  ', 'Inverness');

        $this->assertTrue($created->ok);
        $this->assertTrue($created->createdArtist);
        $this->assertSame(0, $created->votesRemaining);
        $this->assertNotNull($created->artistId);
        $this->assertSame(1, $this->votes->countFor((int) $created->artistId, 'Inverness'));
        $this->assertSame(0, $this->votes->countFor((int) $created->artistId, 'Glasgow'));
        $this->assertTrue($this->votes->all()[9]['nomination']);
        $this->assertSame(array_fill(0, 9, 'Glasgow'), array_slice($this->cache->invalidated, 0, 9));
        $this->assertNull($this->cache->invalidated[9]);

        $blocked = $this->service->nominate($this->voter->id, 'Another Band', 'Perth');
        $this->assertSame('exhausted', $blocked->code);
        $this->assertNull($this->artists->findByKey(ArtistNames::key('Another Band')));
        $this->assertSame(10, $this->voters->findById($this->voter->id)?->votesUsed);
    }

    public function test_nominating_an_existing_name_is_case_insensitive_and_does_not_duplicate(): void
    {
        $result = $this->service->nominate($this->voter->id, '  biffy   CLYRO ', 'Dundee');

        $this->assertTrue($result->ok);
        $this->assertFalse($result->createdArtist);
        $this->assertSame($this->artist->id, $result->artistId);
        $this->assertSame(9, $result->votesRemaining);
        $this->assertSame(1, $this->votes->countFor($this->artist->id, 'Dundee'));
        $this->assertFalse($this->votes->all()[0]['nomination']);
        $this->assertSame(['Dundee'], $this->cache->invalidated);
        $this->assertNull($this->artists->findByKey('biffy   clyro'));
    }

    public function test_invalid_targets_do_not_consume_a_vote(): void
    {
        $this->voter->votesUsed = 3;

        $city = $this->service->cast($this->voter->id, $this->artist->id, 'London');
        $missing = $this->service->cast($this->voter->id, 404, 'Edinburgh');
        $hiddenArtist = $this->artists->insert('Secret Act', 'secret act', 'Indie', 'hidden', 'nomination', 1);
        $hidden = $this->service->cast($this->voter->id, $hiddenArtist->id, 'Glasgow');
        $status = $this->service->cast($this->voter->id, $this->artist->id, 'Glasgow', 'excluded');
        $blank = $this->service->nominate($this->voter->id, '   ', 'Perth');
        $huge = $this->service->nominate($this->voter->id, str_repeat('a', 101), 'Perth');

        $this->assertSame('bad_city', $city->code);
        $this->assertSame(7, $city->votesRemaining);
        $this->assertSame('unknown_artist', $missing->code);
        $this->assertSame('hidden', $hidden->code);
        $this->assertSame('bad_status', $status->code);
        $this->assertSame('bad_name', $blank->code);
        $this->assertSame('bad_name', $huge->code);
        $this->assertSame(3, $this->voter->votesUsed);
        $this->assertSame([], $this->votes->all());
        $this->assertSame([], $this->cache->invalidated);
    }

    public function test_pending_votes_still_use_the_allowance_but_are_not_counted(): void
    {
        $result = $this->service->cast($this->voter->id, $this->artist->id, 'Aberdeen', 'pending');

        $this->assertTrue($result->ok);
        $this->assertSame(9, $result->votesRemaining);
        $this->assertSame(0, $this->votes->countFor($this->artist->id, 'Aberdeen'));
        $this->assertSame('pending', $this->votes->all()[0]['status']);
    }

    public function test_a_failed_insert_rolls_back_the_consumed_slot(): void
    {
        $this->votes->failNext = true;

        try {
            $this->service->cast($this->voter->id, $this->artist->id, 'Aberdeen');
            $this->fail('A failed insert must abort the vote.');
        } catch (RuntimeException) {
            $this->assertSame(0, $this->voters->findById($this->voter->id)?->votesUsed);
            $this->assertSame([], $this->votes->all());
            $this->assertSame([], $this->cache->invalidated);
        }
    }

    public function test_conditional_update_stops_at_ten_and_rolls_back_with_the_insert(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE voters (id INTEGER PRIMARY KEY, votes_used INTEGER NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE votes (id INTEGER PRIMARY KEY AUTOINCREMENT, voter_id INTEGER NOT NULL, artist_id INTEGER NOT NULL, city TEXT NOT NULL)');
        $pdo->exec("INSERT INTO voters (id, votes_used, updated_at) VALUES (1, 0, '2026-01-01 00:00:00')");

        $sql = str_replace(['%s', '%d'], '?', VoteQueries::consumeSlot('voters'));
        $this->assertStringContainsString('votes_used = votes_used + 1', $sql);
        $this->assertStringContainsString('votes_used < ?', $sql);
        $update = $pdo->prepare($sql);

        for ($i = 0; $i < 10; $i++) {
            $update->execute(['2026-01-01 00:00:' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 1, 10]);
            $this->assertSame(1, $update->rowCount(), 'Vote ' . ($i + 1) . ' should consume a slot');
        }

        $update->execute(['2026-01-01 00:00:10', 1, 10]);
        $this->assertSame(0, $update->rowCount());
        $this->assertSame(10, (int) $pdo->query('SELECT votes_used FROM voters WHERE id = 1')->fetchColumn());

        $pdo->exec('UPDATE voters SET votes_used = 9 WHERE id = 1');
        $pdo->beginTransaction();
        $update->execute(['2026-01-02 00:00:00', 1, 10]);
        $this->assertSame(1, $update->rowCount());
        $pdo->rollBack();

        $this->assertSame(9, (int) $pdo->query('SELECT votes_used FROM voters WHERE id = 1')->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn());

        $pdo->beginTransaction();
        $update->execute(['2026-01-02 00:00:00', 1, 10]);
        $pdo->prepare('INSERT INTO votes (voter_id, artist_id, city) VALUES (?, ?, ?)')->execute([1, 4, 'Perth']);
        $pdo->commit();

        $this->assertSame(10, (int) $pdo->query('SELECT votes_used FROM voters WHERE id = 1')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn());
    }

    public function test_vote_sql_rejects_unsafe_table_names(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        VoteQueries::consumeSlot('voters; DROP TABLE voters');
    }

    public function test_artist_names_and_cities_are_canonical(): void
    {
        $this->assertSame(ArtistNames::key('The Snuts'), ArtistNames::key('  the   snuts '));
        $this->assertNull(ArtistNames::clean('   '));
        $this->assertNull(ArtistNames::clean(str_repeat('a', 101)));
        $this->assertNull(ArtistNames::clean('!!!'));
        $this->assertSame('Edinburgh', Cities::canonicalize(' edinburgh '));
        $this->assertNull(Cities::canonicalize('London'));
        $this->assertSame(
            ['Aberdeen', 'Dundee', 'Edinburgh', 'Glasgow', 'Inverness', 'Perth'],
            Cities::ALL
        );
    }
}
