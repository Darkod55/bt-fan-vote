<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

defined('ABSPATH') || exit;

/**
 * SQL shared by the WordPress store and the vote-limit tests.
 *
 * The WHERE clause is the race control: two requests can both see 9 votes
 * used, but InnoDB locks the voter row and only one UPDATE matches
 * `votes_used < limit`. The loser affects 0 rows and records nothing.
 * Run this statement in the same transaction as the vote INSERT.
 */
final class VoteQueries
{
    public static function consumeSlot(string $table): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            throw new \InvalidArgumentException('Unsafe table name.');
        }

        return "UPDATE {$table} SET votes_used = votes_used + 1, updated_at = %s WHERE id = %d AND votes_used < %d";
    }
}
