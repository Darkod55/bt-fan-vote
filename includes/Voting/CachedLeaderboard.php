<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

final class CachedLeaderboard
{
    public function __construct(
        private BallotSource $source,
        private LeaderboardCache $cache,
    ) {
    }

    /**
     * @return list<array{id:int,name:string,genre:string,votes:int,source:string}>
     */
    public function get(): array
    {
        $cached = $this->cache->get();
        if ($cached !== null) {
            return $cached;
        }

        $rows = $this->source->leaderboard();
        $this->cache->put($rows);

        return $rows;
    }
}
