<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface LeaderboardCache
{
    /**
     * @return list<array<string,mixed>>|null
     */
    public function get(string $city): ?array;

    /**
     * @param list<array<string,mixed>> $rows
     */
    public function put(string $city, array $rows): void;

    /**
     * Drop one city, or every city when $city is null (a new artist was added).
     */
    public function invalidate(?string $city): void;
}
