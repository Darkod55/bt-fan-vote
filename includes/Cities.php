<?php

declare(strict_types=1);

namespace BlackTartan\FanVote;

defined('ABSPATH') || exit;

/**
 * The six Black Tartan cities. Each has its own leaderboard; the vote cap does not.
 */
final class Cities
{
    public const ALL = [
        'Aberdeen',
        'Dundee',
        'Edinburgh',
        'Glasgow',
        'Inverness',
        'Perth',
    ];

    public static function canonicalize(string $city): ?string
    {
        $city = preg_replace('/\s+/u', ' ', trim($city)) ?? '';
        foreach (self::ALL as $known) {
            if (strcasecmp($known, $city) === 0) {
                return $known;
            }
        }

        return null;
    }
}
