<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

use BlackTartan\FanVote\Artists\ArtistNames;
use BlackTartan\FanVote\Artists\MatchThresholds;
use BlackTartan\FanVote\Artists\NameMatch;

defined('ABSPATH') || exit;

/**
 * Campaign rules: 10 votes total for the whole lineup. A nomination spends one.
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

    public function cast(int $voterId, int $artistId, string $status = 'counted'): VoteResult
    {
        if (!in_array($status, self::STATUSES, true)) {
            return $this->refuse('bad_status', $voterId);
        }

        $result = $this->unitOfWork->transaction(
            fn (): VoteResult => $this->castInside($voterId, $artistId, $status)
        );
        if ($result->ok) {
            $this->cache->invalidate();
        }

        return $result;
    }

    public function nominate(
        int $voterId,
        string $name,
        string $status = 'counted',
        string $pageUrl = '',
        bool $confirm = false,
        ?MatchThresholds $thresholds = null,
    ): VoteResult {
        if (!in_array($status, self::STATUSES, true)) {
            return $this->refuse('bad_status', $voterId);
        }

        $clean = ArtistNames::clean($name);
        if ($clean === null) {
            return $this->refuse('bad_name', $voterId);
        }
        $key = ArtistNames::key($clean);

        $suggestion = $this->suggestion($voterId, $clean, $key, $confirm, $thresholds ?? MatchThresholds::defaults());
        if ($suggestion !== null) {
            return $suggestion;
        }

        $result = $this->unitOfWork->transaction(
            fn (): VoteResult => $this->nominateInside($voterId, $clean, $key, $status, $pageUrl)
        );
        if ($result->ok) {
            $this->cache->invalidate();
        }

        return $result;
    }

    private function castInside(int $voterId, int $artistId, string $status): VoteResult
    {
        $voter = $this->voters->findById($voterId);
        if ($voter === null) {
            return VoteResult::fail('unknown_voter', 0);
        }
        if ($voter->verifiedAt === null || $voter->verifiedAt === '') {
            return VoteResult::fail('unverified', $this->remaining($voter));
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

        $this->votes->add($voterId, $artistId, $status, false);

        return VoteResult::ok($this->limit - $used, $artistId, false);
    }

    private function suggestion(
        int $voterId,
        string $name,
        string $key,
        bool $confirm,
        MatchThresholds $thresholds,
    ): ?VoteResult {
        if ($confirm || $key === '' || $this->artists->findByKey($key) !== null) {
            return null;
        }

        $voter = $this->voters->findById($voterId);
        if ($voter === null || $voter->verifiedAt === null || $voter->verifiedAt === '') {
            return null;
        }

        $hits = (new NameMatch($thresholds))->suggest($name, $this->artists->candidates());
        if ($hits === []) {
            return null;
        }

        return VoteResult::suggest($this->remaining($voter), $hits);
    }

    private function nominateInside(
        int $voterId,
        string $name,
        string $key,
        string $status,
        string $pageUrl,
    ): VoteResult {
        $voter = $this->voters->findById($voterId);
        if ($voter === null) {
            return VoteResult::fail('unknown_voter', 0);
        }
        if ($voter->verifiedAt === null || $voter->verifiedAt === '') {
            return VoteResult::fail('unverified', $this->remaining($voter));
        }

        $existing = $this->artists->findByKey($key);
        if ($existing !== null && !in_array($existing->status, ['published', 'review'], true)) {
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
                    'review',
                    'nomination',
                    $voterId,
                    $pageUrl !== '' ? $pageUrl : null
                );
                $created = true;
            } catch (DuplicateArtistException) {
                $existing = $this->artists->findByKey($key);
            }
        }

        if (!$existing instanceof Artist || $existing->id === null) {
            throw new \RuntimeException('Artist could not be saved.');
        }
        if (!in_array($existing->status, ['published', 'review'], true)) {
            throw new \RuntimeException('Artist is not open for votes.');
        }

        $this->votes->add($voterId, $existing->id, $status, $created);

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
