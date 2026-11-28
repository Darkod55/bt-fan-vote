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

        $reordered = $this->wordOrderDistance($left, $right);
        if ($reordered !== null) {
            return $reordered;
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

    /**
     * "Brooks Johnny" and "Johnny Brooks" share the same words.
     * A small typo inside one of those words still counts.
     */
    private function wordOrderDistance(string $left, string $right): ?int
    {
        $leftWords = preg_split('/\s+/', $left) ?: [];
        $rightWords = preg_split('/\s+/', $right) ?: [];
        $leftWords = array_values(array_filter($leftWords, static fn (string $word): bool => $word !== ''));
        $rightWords = array_values(array_filter($rightWords, static fn (string $word): bool => $word !== ''));
        if (count($leftWords) < 2 || count($leftWords) !== count($rightWords)) {
            return null;
        }

        $sortedLeft = $leftWords;
        $sortedRight = $rightWords;
        sort($sortedLeft, SORT_STRING);
        sort($sortedRight, SORT_STRING);
        if ($sortedLeft === $sortedRight) {
            return 1;
        }

        $used = [];
        $total = 0;
        foreach ($leftWords as $word) {
            $best = null;
            $bestIndex = null;
            foreach ($rightWords as $index => $other) {
                if (isset($used[$index]) || strlen($word) > 255 || strlen($other) > 255) {
                    continue;
                }
                $step = levenshtein($word, $other);
                if ($best === null || $step < $best) {
                    $best = $step;
                    $bestIndex = $index;
                }
            }
            if ($best === null || $bestIndex === null || $best > $this->allowedDistance($word, $rightWords[$bestIndex])) {
                return null;
            }
            $used[$bestIndex] = true;
            $total += $best;
        }

        return max(1, $total);
    }

    private function allowedDistance(string $left, string $right): int
    {
        $length = max(strlen($left), strlen($right));
        $byRatio = (int) floor($length * $this->thresholds->maxRatio);

        return max(1, min($this->thresholds->maxDistance, $byRatio));
    }
}
