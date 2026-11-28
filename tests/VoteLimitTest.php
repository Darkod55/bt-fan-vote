<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Artists\ArtistNames;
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
        $this->voter = $this->voters->insert('fan@example.com', 'fan@example.com', true, 'ip', '2026-01-01 00:00:00');
        $this->artist = $this->artists->insert(
            'Biffy Clyro',
            ArtistNames::key('Biffy Clyro'),
            'Rock',
            'published',
            'seed',
            null
        );
    }

    public function test_an_unverified_voter_cannot_spend_a_vote(): void
    {
        $unverified = $this->voters->insert('new@example.com', 'new@example.com', true, 'ip');

        $vote = $this->service->cast($unverified->id, $this->artist->id);
        $nomination = $this->service->nominate($unverified->id, 'Another Band');

        $this->assertSame('unverified', $vote->code);
        $this->assertSame('unverified', $nomination->code);
        $this->assertSame(10, $vote->votesRemaining);
        $this->assertSame(0, $unverified->votesUsed);
        $this->assertSame([], $this->votes->all());
        $this->assertNull($this->artists->findByKey(ArtistNames::key('Another Band')));
    }

    public function test_ten_votes_are_the_whole_campaign_and_the_eleventh_is_refused(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $result = $this->service->cast($this->voter->id, $this->artist->id);
            $this->assertTrue($result->ok);
            $this->assertSame(9 - $i, $result->votesRemaining);
        }

        $eleventh = $this->service->cast($this->voter->id, $this->artist->id);

        $this->assertFalse($eleventh->ok);
        $this->assertSame('exhausted', $eleventh->code);
        $this->assertSame(0, $eleventh->votesRemaining);
        $this->assertSame(10, $this->voters->findById($this->voter->id)?->votesUsed);
        $this->assertCount(10, $this->votes->all());
        $this->assertSame(10, $this->votes->countFor($this->artist->id));
        $this->assertSame(10, $this->cache->invalidations);
    }

    public function test_a_nomination_uses_one_vote_and_waits_for_review(): void
    {
        for ($i = 0; $i < 9; $i++) {
            $this->assertTrue($this->service->cast($this->voter->id, $this->artist->id)->ok);
        }

        $created = $this->service->nominate($this->voter->id, '  Local Band  ');

        $this->assertTrue($created->ok);
        $this->assertTrue($created->createdArtist);
        $this->assertSame(0, $created->votesRemaining);
        $this->assertNotNull($created->artistId);
        $this->assertSame('review', $this->artists->findById((int) $created->artistId)?->status);
        $this->assertNotContains(
            $created->artistId,
            array_map(static fn (Artist $artist): ?int => $artist->id, $this->artists->published())
        );
        $this->assertSame(1, $this->votes->countFor((int) $created->artistId));
        $this->assertTrue($this->votes->all()[9]['nomination']);
        $this->assertSame(10, $this->cache->invalidations);

        $blocked = $this->service->nominate($this->voter->id, 'Another Band');
        $this->assertSame('exhausted', $blocked->code);
        $this->assertNull($this->artists->findByKey(ArtistNames::key('Another Band')));
        $this->assertSame(10, $this->voters->findById($this->voter->id)?->votesUsed);
        $this->assertSame(10, $this->cache->invalidations);
    }

    public function test_a_second_nomination_of_a_name_in_review_does_not_duplicate_it(): void
    {
        $page = 'https://blacktartan.example/lineup';
        $first = $this->service->nominate($this->voter->id, 'Local Band', 'counted', $page);
        $other = $this->voters->insert('other@example.com', 'other@example.com', true, 'ip', '2026-01-01 00:00:00');
        $again = $this->service->nominate($other->id, 'local band');

        $this->assertTrue($again->ok);
        $this->assertFalse($again->createdArtist);
        $this->assertSame($first->artistId, $again->artistId);
        $saved = $this->artists->findById((int) $first->artistId);
        $this->assertSame('review', $saved?->status);
        $this->assertSame($page, $saved?->pageUrl);
        $this->assertSame(2, $this->votes->countFor((int) $first->artistId));
        $this->assertNotContains(
            $first->artistId,
            array_map(static fn (Artist $artist): ?int => $artist->id, $this->artists->published())
        );

        $direct = $this->service->cast($other->id, (int) $first->artistId);
        $this->assertSame('hidden', $direct->code);
    }

    public function test_a_close_spelling_is_suggested_until_the_fan_confirms_a_new_name(): void
    {
        $capaldi = $this->artists->insert(
            'Lewis Capaldi',
            ArtistNames::key('Lewis Capaldi'),
            'Pop',
            'published',
            'seed',
            null
        );

        $suggested = $this->service->nominate($this->voter->id, 'Lewis Capaldy');

        $this->assertSame('suggest', $suggested->code);
        $this->assertSame($capaldi->id, $suggested->suggestions[0]['id'] ?? null);
        $this->assertSame(0, $this->voter->votesUsed);
        $this->assertNull($this->artists->findByKey(ArtistNames::key('Lewis Capaldy')));

        $confirmed = $this->service->nominate($this->voter->id, 'Lewis Capaldy', 'counted', '', true);

        $this->assertTrue($confirmed->ok);
        $this->assertTrue($confirmed->createdArtist);
        $this->assertSame('review', $this->artists->findById((int) $confirmed->artistId)?->status);
        $this->assertSame(1, $this->voter->votesUsed);
    }

    public function test_snuts_votes_for_the_snuts(): void
    {
        $snuts = $this->artists->insert(
            'The Snuts',
            ArtistNames::key('The Snuts'),
            'Indie Rock',
            'published',
            'seed',
            null
        );

        $result = $this->service->nominate($this->voter->id, 'Snuts');

        $this->assertTrue($result->ok);
        $this->assertFalse($result->createdArtist);
        $this->assertSame($snuts->id, $result->artistId);
        $this->assertSame(1, $this->votes->countFor((int) $snuts->id));
    }

    public function test_nominating_an_existing_name_is_case_insensitive_and_does_not_duplicate(): void
    {
        $result = $this->service->nominate($this->voter->id, '  biffy   CLYRO ');

        $this->assertTrue($result->ok);
        $this->assertFalse($result->createdArtist);
        $this->assertSame($this->artist->id, $result->artistId);
        $this->assertSame(9, $result->votesRemaining);
        $this->assertSame(1, $this->votes->countFor($this->artist->id));
        $this->assertFalse($this->votes->all()[0]['nomination']);
        $this->assertSame(1, $this->cache->invalidations);
        $this->assertNull($this->artists->findByKey('biffy   clyro'));
    }

    public function test_invalid_targets_do_not_consume_a_vote(): void
    {
        $this->voter->votesUsed = 3;

        $missing = $this->service->cast($this->voter->id, 404);
        $hiddenArtist = $this->artists->insert('Secret Act', 'secret act', 'Indie', 'hidden', 'nomination', 1);
        $hidden = $this->service->cast($this->voter->id, $hiddenArtist->id);
        $status = $this->service->cast($this->voter->id, $this->artist->id, 'excluded');
        $blank = $this->service->nominate($this->voter->id, '   ');
        $huge = $this->service->nominate($this->voter->id, str_repeat('a', 101));

        $this->assertSame(7, $missing->votesRemaining);
        $this->assertSame('unknown_artist', $missing->code);
        $this->assertSame('hidden', $hidden->code);
        $this->assertSame('bad_status', $status->code);
        $this->assertSame('bad_name', $blank->code);
        $this->assertSame('bad_name', $huge->code);
        $this->assertSame(3, $this->voter->votesUsed);
        $this->assertSame([], $this->votes->all());
        $this->assertSame(0, $this->cache->invalidations);
    }

    public function test_pending_votes_still_use_the_allowance_but_are_not_counted(): void
    {
        $result = $this->service->cast($this->voter->id, $this->artist->id, 'pending');

        $this->assertTrue($result->ok);
        $this->assertSame(9, $result->votesRemaining);
        $this->assertSame(0, $this->votes->countFor($this->artist->id));
        $this->assertSame('pending', $this->votes->all()[0]['status']);
    }

    public function test_a_failed_insert_rolls_back_the_consumed_slot(): void
    {
        $this->votes->failNext = true;

        try {
            $this->service->cast($this->voter->id, $this->artist->id);
            $this->fail('A failed insert must abort the vote.');
        } catch (RuntimeException) {
            $this->assertSame(0, $this->voters->findById($this->voter->id)?->votesUsed);
            $this->assertSame([], $this->votes->all());
            $this->assertSame(0, $this->cache->invalidations);
        }
    }

    public function test_conditional_update_stops_at_ten_and_rolls_back_with_the_insert(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE voters (id INTEGER PRIMARY KEY, votes_used INTEGER NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE votes (id INTEGER PRIMARY KEY AUTOINCREMENT, voter_id INTEGER NOT NULL, artist_id INTEGER NOT NULL)');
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
        $pdo->prepare('INSERT INTO votes (voter_id, artist_id) VALUES (?, ?)')->execute([1, 4]);
        $pdo->commit();

        $this->assertSame(10, (int) $pdo->query('SELECT votes_used FROM voters WHERE id = 1')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn());
    }

    public function test_vote_sql_rejects_unsafe_table_names(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        VoteQueries::consumeSlot('voters; DROP TABLE voters');
    }

    public function test_artist_names_are_canonical(): void
    {
        $this->assertSame(ArtistNames::key('The Snuts'), ArtistNames::key('  the   snuts '));
        $this->assertNull(ArtistNames::clean('   '));
        $this->assertNull(ArtistNames::clean(str_repeat('a', 101)));
        $this->assertNull(ArtistNames::clean('!!!'));
    }
}
