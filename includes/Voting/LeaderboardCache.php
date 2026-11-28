<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface LeaderboardCache
{
    /**
     * @return list<array<string,mixed>>|null
     */
    public function get(): ?array;

    /**
     * @param list<array<string,mixed>> $rows
     */
    public function put(array $rows): void;

    /**
     * Drop the single campaign leaderboard.
     */
    public function invalidate(): void;
}
