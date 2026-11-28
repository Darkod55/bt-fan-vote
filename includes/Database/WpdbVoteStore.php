<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\VoteStore;

defined('ABSPATH') || exit;

final class WpdbVoteStore implements VoteStore
{
    private \wpdb $wpdb;

    private TableNames $tables;

    public function __construct(?\wpdb $wpdb = null)
    {
        if (!$wpdb instanceof \wpdb) {
            global $wpdb;
        }
        if (!$wpdb instanceof \wpdb) {
            throw new \RuntimeException('WordPress database is unavailable.');
        }
        $this->wpdb = $wpdb;
        $this->tables = new TableNames($this->wpdb->prefix);
    }

    public function add(int $voterId, int $artistId, string $status, bool $isNomination): void
    {
        $saved = $this->wpdb->insert(
            $this->tables->votes(),
            [
                'voter_id' => $voterId,
                'artist_id' => $artistId,
                'status' => $status,
                'is_nomination' => $isNomination ? 1 : 0,
                'created_at' => gmdate('Y-m-d H:i:s'),
                'expires_at' => null,
            ],
            ['%d', '%d', '%s', '%d', '%s', '%s']
        );

        if ($saved === false) {
            throw new \RuntimeException('Could not record the vote.');
        }
    }

    public function totals(): array
    {
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT artist_id, COUNT(*) AS votes
                FROM {$this->tables->votes()}
                WHERE status = 'counted'
                  AND (expires_at IS NULL OR expires_at > %s)
                GROUP BY artist_id",
                gmdate('Y-m-d H:i:s')
            ),
            ARRAY_A
        );

        $totals = [];
        if (!is_array($rows)) {
            return $totals;
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $totals[(int) $row['artist_id']] = (int) $row['votes'];
        }

        return $totals;
    }
}
