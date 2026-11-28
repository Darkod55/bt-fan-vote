<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Artists;

defined('ABSPATH') || exit;

/**
 * How close a typed name has to be before it is offered as a suggestion.
 * Filters: bt_fan_vote_match_ratio, bt_fan_vote_match_distance, bt_fan_vote_match_similar.
 */
final class MatchThresholds
{
    public function __construct(
        public readonly float $maxRatio = 0.34,
        public readonly int $maxDistance = 2,
        public readonly float $minSimilar = 80.0,
    ) {
    }

    public static function defaults(): self
    {
        return new self();
    }

    public static function fromFilters(): self
    {
        if (!function_exists('apply_filters')) {
            return self::defaults();
        }

        $ratio = apply_filters('bt_fan_vote_match_ratio', 0.34);
        $distance = apply_filters('bt_fan_vote_match_distance', 2);
        $similar = apply_filters('bt_fan_vote_match_similar', 80.0);

        return new self(
            is_numeric($ratio) ? max(0.05, min(0.6, (float) $ratio)) : 0.34,
            is_numeric($distance) ? max(1, min(4, (int) $distance)) : 2,
            is_numeric($similar) ? max(50.0, min(100.0, (float) $similar)) : 80.0,
        );
    }
}
