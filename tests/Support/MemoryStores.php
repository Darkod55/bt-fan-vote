<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests\Support;

use BlackTartan\FanVote\Voting\Artist;
use BlackTartan\FanVote\Voting\ArtistStore;
use BlackTartan\FanVote\Voting\DuplicateArtistException;
use BlackTartan\FanVote\Voting\DuplicateVoterException;
use BlackTartan\FanVote\Voting\LeaderboardCache;
use BlackTartan\FanVote\Voting\UnitOfWork;
use BlackTartan\FanVote\Voting\VoteStore;
use BlackTartan\FanVote\Voting\Voter;
use BlackTartan\FanVote\Voting\VoterStore;
use RuntimeException;

final class MemoryVoterStore implements VoterStore
{
    /** @var array<int,Voter> */
    private array $byId = [];

    private int $next = 1;

    public function findByEmail(string $normalized): ?Voter
    {
        foreach ($this->byId as $voter) {
            if ($voter->emailNormalized === $normalized) {
                return $voter;
            }
        }

        return null;
    }

    public function findById(int $id): ?Voter
    {
        return $this->byId[$id] ?? null;
    }

    public function insert(string $normalized, string $original, bool $consent, string $ipHash, ?string $verifiedAt = null): Voter
    {
        if ($this->findByEmail($normalized) !== null) {
            throw new DuplicateVoterException($normalized);
        }

        $voter = new Voter($this->next++, $normalized, $original, 0, $consent, $verifiedAt, $ipHash);
        $this->byId[$voter->id] = $voter;

        return $voter;
    }

    public function markVerified(int $voterId, string $verifiedAt): void
    {
        $current = $this->byId[$voterId] ?? null;
        if ($current === null || ($current->verifiedAt !== null && $current->verifiedAt !== '')) {
            return;
        }

        $this->byId[$voterId] = new Voter(
            $current->id,
            $current->emailNormalized,
            $current->emailOriginal,
            $current->votesUsed,
            $current->consent,
            $verifiedAt,
            $current->ipHash
        );
    }

    public function consumeSlot(int $voterId, int $limit): ?int
    {
        $voter = $this->byId[$voterId] ?? null;
        if ($voter === null || $voter->votesUsed >= $limit) {
            return null;
        }

        $voter->votesUsed++;

        return $voter->votesUsed;
    }

    public function touch(int $voterId, string $ipHash): void
    {
        if (isset($this->byId[$voterId])) {
            $this->byId[$voterId]->ipHash = $ipHash;
        }
    }

    /**
     * @return array<int,Voter>
     */
    public function export(): array
    {
        $copy = [];
        foreach ($this->byId as $id => $voter) {
            $copy[$id] = clone $voter;
        }

        return $copy;
    }

    /**
     * @param array<int,Voter> $byId
     */
    public function import(array $byId): void
    {
        $this->byId = $byId;
    }
}

final class MemoryArtistStore implements ArtistStore
{
    /** @var array<int,Artist> */
    private array $byId = [];

    private int $next = 1;

    public function findById(int $id): ?Artist
    {
        return $this->byId[$id] ?? null;
    }

    public function findByKey(string $key): ?Artist
    {
        foreach ($this->byId as $artist) {
            if ($artist->nameKey === $key) {
                return $artist;
            }
        }

        return null;
    }

    public function insert(
        string $name,
        string $nameKey,
        string $genre,
        string $status,
        string $source,
        ?int $nominatedBy,
        ?string $pageUrl = null,
    ): Artist {
        if ($this->findByKey($nameKey) !== null) {
            throw new DuplicateArtistException($nameKey);
        }

        $artist = new Artist($this->next++, $name, $nameKey, $genre, $status, $source, $nominatedBy, $pageUrl);
        $this->byId[$artist->id] = $artist;

        return $artist;
    }

    public function published(): array
    {
        $rows = array_values(array_filter(
            $this->byId,
            static fn (Artist $artist): bool => $artist->status === 'published'
        ));
        usort($rows, static fn (Artist $a, Artist $b): int => strcmp($a->name, $b->name));

        return $rows;
    }

    public function candidates(): array
    {
        $rows = array_values(array_filter(
            $this->byId,
            static fn (Artist $artist): bool => in_array($artist->status, ['published', 'review'], true)
        ));
        usort($rows, static fn (Artist $a, Artist $b): int => strcmp($a->name, $b->name));

        return $rows;
    }

    /**
     * @return array<int,Artist>
     */
    public function export(): array
    {
        return $this->byId;
    }

    /**
     * @param array<int,Artist> $byId
     */
    public function import(array $byId): void
    {
        $this->byId = $byId;
    }
}

final class MemoryVoteStore implements VoteStore
{
    public bool $failNext = false;

    /** @var list<array{voter:int,artist:int,status:string,nomination:bool}> */
    private array $rows = [];

    public function add(int $voterId, int $artistId, string $status, bool $isNomination): void
    {
        if ($this->failNext) {
            $this->failNext = false;
            throw new RuntimeException('insert failed');
        }

        $this->rows[] = [
            'voter' => $voterId,
            'artist' => $artistId,
            'status' => $status,
            'nomination' => $isNomination,
        ];
    }

    public function totals(): array
    {
        $totals = [];
        foreach ($this->rows as $row) {
            if ($row['status'] !== 'counted') {
                continue;
            }
            $totals[$row['artist']] = ($totals[$row['artist']] ?? 0) + 1;
        }

        return $totals;
    }

    public function countFor(int $artistId): int
    {
        return $this->totals()[$artistId] ?? 0;
    }

    /**
     * @return list<array{voter:int,artist:int,status:string,nomination:bool}>
     */
    public function all(): array
    {
        return $this->rows;
    }

    /**
     * @return list<array{voter:int,artist:int,status:string,nomination:bool}>
     */
    public function export(): array
    {
        return $this->rows;
    }

    /**
     * @param list<array{voter:int,artist:int,status:string,nomination:bool}> $rows
     */
    public function import(array $rows): void
    {
        $this->rows = $rows;
    }
}

final class MemoryLeaderboardCache implements LeaderboardCache
{
    /** @var list<array<string,mixed>>|null */
    private ?array $rows = null;

    public int $invalidations = 0;

    public function get(): ?array
    {
        return $this->rows;
    }

    public function put(array $rows): void
    {
        $this->rows = $rows;
    }

    public function invalidate(): void
    {
        $this->invalidations++;
        $this->rows = null;
    }
}

final class MemoryUnitOfWork implements UnitOfWork
{
    public function __construct(
        private MemoryVoterStore $voters,
        private MemoryArtistStore $artists,
        private MemoryVoteStore $votes,
    ) {
    }

    public function transaction(callable $callback): mixed
    {
        $voters = $this->voters->export();
        $artists = $this->artists->export();
        $votes = $this->votes->export();

        try {
            return $callback();
        } catch (\Throwable $error) {
            $this->voters->import($voters);
            $this->artists->import($artists);
            $this->votes->import($votes);
            throw $error;
        }
    }
}
