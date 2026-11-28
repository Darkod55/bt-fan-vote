<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Artists;

use BlackTartan\FanVote\Voting\Artist;

defined('ABSPATH') || exit;

/**
 * Exact key matches and close spellings against artists already stored.
 * Public callers pass published artists only, so names still in review stay private.
 */
final class NameMatch
{
    public function __construct(private MatchThresholds $thresholds)
    {
    }

    /**
     * @param list<Artist> $artists
     * @return list<array{id:int,name:string,status:string,distance:int}>
     */
    public function suggest(string $typed, array $artists, bool $publishedOnly = false): array
    {
        $key = ArtistNames::key($typed);
        if ($key === '') {
            return [];
        }

        $hits = [];
        foreach ($artists as $artist) {
            if (!$artist instanceof Artist || $artist->id === null) {
                continue;
            }
            if ($artist->status === 'hidden') {
                continue;
            }
            if ($publishedOnly && $artist->status !== 'published') {
                continue;
            }
            if (!$publishedOnly && !in_array($artist->status, ['published', 'review'], true)) {
                continue;
            }

            $other = $artist->nameKey !== '' ? $artist->nameKey : ArtistNames::key($artist->name);
            $distance = $this->closeness($key, $other);
            if ($distance === null) {
                continue;
            }

            $hits[] = [
                'id' => $artist->id,
                'name' => $artist->name,
                'status' => $artist->status,
                'distance' => $distance,
            ];
        }

        usort($hits, static function (array $a, array $b): int {
            if ($a['distance'] !== $b['distance']) {
                return $a['distance'] <=> $b['distance'];
            }

            return strcmp($a['name'], $b['name']);
        });

        return array_slice($hits, 0, 3);
    }

    private function closeness(string $left, string $right): ?int
    {
        if ($left === '' || $right === '') {
            return null;
        }
        if ($left === $right) {
            return 0;
        }
        if (strlen($left) > 255 || strlen($right) > 255 || strlen($left) < 4) {
            return null;
        }

        $distance = levenshtein($left, $right);
        $allowed = $this->allowedDistance($left, $right);
        if ($distance <= $allowed) {
            return $distance;
        }

        similar_text($left, $right, $percent);
        $leftSound = metaphone(str_replace(' ', '', $left));
        $rightSound = metaphone(str_replace(' ', '', $right));
        $soundsAlike = $leftSound !== '' && $leftSound === $rightSound;
        if ($soundsAlike && $percent >= $this->thresholds->minSimilar && $distance <= $this->thresholds->maxDistance + 1) {
            return $distance;
        }

        return null;
    }

    private function allowedDistance(string $left, string $right): int
    {
        $length = max(strlen($left), strlen($right));
        $byRatio = (int) floor($length * $this->thresholds->maxRatio);

        return max(1, min($this->thresholds->maxDistance, $byRatio));
    }
}
