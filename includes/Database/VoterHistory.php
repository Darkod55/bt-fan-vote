<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\BallotSummary;

defined('ABSPATH') || exit;

/**
 * Ballots belonging to one voter. Callers must already know that voter from the session.
 */
final class VoterHistory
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

    /**
     * @return list<array{artist_id:int,name:string,votes:int,nominated:bool,hidden:bool,review:bool}>
     */
    public function forVoter(int $voterId): array
    {
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT v.artist_id, artists.name, artists.status AS artist_status, v.is_nomination, v.created_at
                FROM {$this->tables->votes()} v
                INNER JOIN {$this->tables->artists()} artists ON artists.id = v.artist_id
                WHERE v.voter_id = %d
                  AND (v.expires_at IS NULL OR v.expires_at > %s)",
                $voterId,
                gmdate('Y-m-d H:i:s')
            ),
            ARRAY_A
        );

        $ballots = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $artistStatus = (string) ($row['artist_status'] ?? '');
                $review = $artistStatus === 'review';
                $hidden = !$review && $artistStatus !== 'published';
                $ballots[] = [
                    'artist_id' => (int) $row['artist_id'],
                    'name' => $hidden ? '' : (string) $row['name'],
                    'hidden' => $hidden,
                    'review' => $review,
                    'is_nomination' => (int) ($row['is_nomination'] ?? 0) === 1,
                    'created_at' => (string) $row['created_at'],
                ];
            }
        }

        $grouped = (new BallotSummary())->group($ballots);
        $seen = array_column($grouped, 'artist_id');
        $nominated = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT id, name, status, created_at FROM {$this->tables->artists()} WHERE nominated_by = %d",
                $voterId
            ),
            ARRAY_A
        );
        if (!is_array($nominated)) {
            return $grouped;
        }
        foreach ($nominated as $row) {
            if (!is_array($row) || in_array((int) $row['id'], $seen, true)) {
                continue;
            }
            $artistStatus = (string) ($row['status'] ?? '');
            $review = $artistStatus === 'review';
            $hidden = !$review && $artistStatus !== 'published';
            $grouped[] = [
                'artist_id' => (int) $row['id'],
                'name' => $hidden ? '' : (string) $row['name'],
                'votes' => 0,
                'nominated' => true,
                'hidden' => $hidden,
                'review' => $review,
            ];
        }

        return $grouped;
    }
}
