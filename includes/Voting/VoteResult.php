<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

final class VoteResult
{
    /**
     * @param list<array{id:int,name:string,status:string,distance:int}> $suggestions
     */
    private function __construct(
        public readonly bool $ok,
        public readonly string $code,
        public readonly int $votesRemaining,
        public readonly ?int $artistId,
        public readonly bool $createdArtist,
        public readonly array $suggestions = [],
    ) {
    }

    public static function ok(int $remaining, int $artistId, bool $created): self
    {
        return new self(true, 'ok', $remaining, $artistId, $created);
    }

    public static function fail(string $code, int $remaining): self
    {
        return new self(false, $code, $remaining, null, false);
    }

    /**
     * @param list<array{id:int,name:string,status:string,distance:int}> $suggestions
     */
    public static function suggest(int $remaining, array $suggestions): self
    {
        return new self(false, 'suggest', $remaining, null, false, $suggestions);
    }
}
