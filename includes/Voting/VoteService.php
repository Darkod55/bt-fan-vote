<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

use BlackTartan\FanVote\Artists\ArtistNames;
use BlackTartan\FanVote\Cities;

defined('ABSPATH') || exit;

/**
 * Campaign rules: 10 votes total, shared by every city. A nomination spends one.
 *
 * The slot is taken with consumeSlot() inside a transaction, and the vote row
 * is inserted before commit. A failed insert throws, the unit of work rolls
 * the counter back, and the leaderboard cache is left alone.
 */
final class VoteService
{
    private const STATUSES = ['counted', 'pending'];

    public function __construct(
        private VoterStore $voters,
        private ArtistStore $artists,
        private VoteStore $votes,
        private UnitOfWork $unitOfWork,
        private LeaderboardCache $cache,
        private int $limit = 10,
    ) {
        if ($this->limit < 1) {
            throw new \InvalidArgumentException('Vote limit must be at least 1.');
        }
    }

    public function limit(): int
    {
        return $this->limit;
    }

    public function cast(int $voterId, int $artistId, string $city, string $status = 'counted'): VoteResult
    {
        $canonical = Cities::canonicalize($city);
        if ($canonical === null) {
            return $this->refuse('bad_city', $voterId);
        }
        if (!in_array($status, self::STATUSES, true)) {
            return $this->refuse('bad_status', $voterId);
        }

        $result = $this->unitOfWork->transaction(
            fn (): VoteResult => $this->castInside($voterId, $artistId, $canonical, $status)
        );
        if ($result->ok) {
            $this->cache->invalidate($canonical);
        }

        return $result;
    }

    public function nominate(int $voterId, string $name, string $city, string $status = 'counted'): VoteResult
    {
        $canonical = Cities::canonicalize($city);
        if ($canonical === null) {
            return $this->refuse('bad_city', $voterId);
        }
        if (!in_array($status, self::STATUSES, true)) {
            return $this->refuse('bad_status', $voterId);
        }

        $clean = ArtistNames::clean($name);
        if ($clean === null) {
            return $this->refuse('bad_name', $voterId);
        }
        $key = ArtistNames::key($clean);

        $result = $this->unitOfWork->transaction(
            fn (): VoteResult => $this->nominateInside($voterId, $clean, $key, $canonical, $status)
        );
        if ($result->ok) {
            $this->cache->invalidate($result->createdArtist ? null : $canonical);
        }

        return $result;
    }

    private function castInside(int $voterId, int $artistId, string $city, string $status): VoteResult
    {
        $voter = $this->voters->findById($voterId);
        if ($voter === null) {
            return VoteResult::fail('unknown_voter', 0);
        }

        $artist = $this->artists->findById($artistId);
        if ($artist === null) {
            return VoteResult::fail('unknown_artist', $this->remaining($voter));
        }
        if ($artist->status !== 'published') {
            return VoteResult::fail('hidden', $this->remaining($voter));
        }

        $used = $this->voters->consumeSlot($voterId, $this->limit);
        if ($used === null) {
            return VoteResult::fail('exhausted', 0);
        }

        $this->votes->add($voterId, $artistId, $city, $status, false);

        return VoteResult::ok($this->limit - $used, $artistId, false);
    }

    private function nominateInside(
        int $voterId,
        string $name,
        string $key,
        string $city,
        string $status,
    ): VoteResult {
        $voter = $this->voters->findById($voterId);
        if ($voter === null) {
            return VoteResult::fail('unknown_voter', 0);
        }

        $existing = $this->artists->findByKey($key);
        if ($existing !== null && $existing->status !== 'published') {
            return VoteResult::fail('hidden', $this->remaining($voter));
        }

        $used = $this->voters->consumeSlot($voterId, $this->limit);
        if ($used === null) {
            return VoteResult::fail('exhausted', 0);
        }

        $created = false;
        if ($existing === null) {
            try {
                $existing = $this->artists->insert(
                    $name,
                    $key,
                    'Fan nomination',
                    'published',
                    'nomination',
                    $voterId
                );
                $created = true;
            } catch (DuplicateArtistException) {
                $existing = $this->artists->findByKey($key);
            }
        }

        if (!$existing instanceof Artist || $existing->id === null) {
            throw new \RuntimeException('Artist could not be saved.');
        }
        if ($existing->status !== 'published') {
            throw new \RuntimeException('Artist is not open for votes.');
        }

        $this->votes->add($voterId, $existing->id, $city, $status, $created);

        return VoteResult::ok($this->limit - $used, $existing->id, $created);
    }

    private function refuse(string $code, int $voterId): VoteResult
    {
        $voter = $this->voters->findById($voterId);

        return VoteResult::fail($code, $voter === null ? 0 : $this->remaining($voter));
    }

    private function remaining(Voter $voter): int
    {
        return max(0, $this->limit - $voter->votesUsed);
    }
}
