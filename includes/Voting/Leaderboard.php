<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

final class Leaderboard
{
    /**
     * @param list<Artist> $artists
     * @param array<int,int> $totals
     * @return list<array{id:int,name:string,genre:string,votes:int,source:string}>
     */
    public function compose(array $artists, array $totals): array
    {
        $rows = [];
        foreach ($artists as $artist) {
            if ($artist->status !== 'published' || $artist->id === null) {
                continue;
            }
            $rows[] = [
                'id' => $artist->id,
                'name' => $artist->name,
                'genre' => $artist->genre,
                'votes' => (int) ($totals[$artist->id] ?? 0) + $artist->seedVotes,
                'source' => $artist->source,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['votes'] !== $b['votes']) {
                return $b['votes'] <=> $a['votes'];
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $rows;
    }
}
