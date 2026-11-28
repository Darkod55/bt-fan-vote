<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

final class CachedLeaderboard
{
    public function __construct(
        private CityBallotSource $source,
        private LeaderboardCache $cache,
    ) {
    }

    /**
     * @return list<array{id:int,name:string,genre:string,votes:int,source:string}>
     */
    public function forCity(string $city): array
    {
        $cached = $this->cache->get($city);
        if ($cached !== null) {
            return $cached;
        }

        $rows = $this->source->forCity($city);
        $this->cache->put($city, $rows);

        return $rows;
    }
}
