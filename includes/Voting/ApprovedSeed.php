<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

/**
 * Opening tally for a nomination when an admin approves it.
 * It is not a vote from the fan who submitted the name.
 */
final class ApprovedSeed
{
    public const VOTES = 5;

    public static function amount(): int
    {
        if (!function_exists('apply_filters')) {
            return self::VOTES;
        }

        $amount = apply_filters('bt_fan_vote_approved_seed_votes', self::VOTES);

        return is_numeric($amount) ? max(0, (int) $amount) : self::VOTES;
    }

    public static function grant(\wpdb $wpdb, string $table, int $artistId): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return;
        }

        $wpdb->query($wpdb->prepare(
            "UPDATE `{$table}` SET seed_votes = %d WHERE id = %d AND seed_votes = 0 AND source = 'nomination'",
            self::amount(),
            $artistId
        ));
    }
}
