<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface ArtistStore
{
    public function findById(int $id): ?Artist;

    public function findByKey(string $key): ?Artist;

    public function insert(
        string $name,
        string $nameKey,
        string $genre,
        string $status,
        string $source,
        ?int $nominatedBy,
        ?string $pageUrl = null,
    ): Artist;

    /**
     * @return list<Artist>
     */
    public function published(): array;

    /**
     * Published and in-review artists, the set used for duplicate checks.
     *
     * @return list<Artist>
     */
    public function candidates(): array;
}
