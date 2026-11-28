<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

final class Artist
{
    public function __construct(
        public ?int $id,
        public readonly string $name,
        public readonly string $nameKey,
        public readonly string $genre,
        public string $status,
        public readonly string $source,
        public readonly ?int $nominatedBy,
        public readonly ?string $pageUrl = null,
        public readonly int $seedVotes = 0,
    ) {
    }
}
