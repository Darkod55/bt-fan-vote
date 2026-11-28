<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\DuplicateVoterException;
use BlackTartan\FanVote\Voting\Voter;
use BlackTartan\FanVote\Voting\VoterStore;

defined('ABSPATH') || exit;

final class WpdbVoterStore implements VoterStore
{
    private \wpdb $wpdb;

    private TableNames $tables;

    public function __construct(?\wpdb $wpdb = null)
    {
        $this->wpdb = $this->resolve($wpdb);
        $this->tables = new TableNames($this->wpdb->prefix);
    }

    public function findByEmail(string $normalized): ?Voter
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->tables->voters()} WHERE email_normalized = %s",
                $normalized
            ),
            ARRAY_A
        );

        return is_array($row) ? $this->map($row) : null;
    }

    public function findById(int $id): ?Voter
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->tables->voters()} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );

        return is_array($row) ? $this->map($row) : null;
    }

    public function insert(string $normalized, string $original, bool $consent, string $ipHash, ?string $verifiedAt = null): Voter
    {
        $now = gmdate('Y-m-d H:i:s');
        $saved = $this->wpdb->insert(
            $this->tables->voters(),
            [
                'email_normalized' => $normalized,
                'email_original' => $original,
                'votes_used' => 0,
                'consent' => $consent ? 1 : 0,
                'verified_at' => $verifiedAt,
                'ip_hash' => $ipHash,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s']
        );

        if ($saved === false) {
            if (stripos((string) $this->wpdb->last_error, 'Duplicate') !== false) {
                throw new DuplicateVoterException($normalized);
            }
            throw new \RuntimeException('Could not save the voter.');
        }

        $voter = $this->findById((int) $this->wpdb->insert_id);
        if (!$voter instanceof Voter) {
            throw new \RuntimeException('Could not reload the voter.');
        }

        return $voter;
    }

    public function consumeSlot(int $voterId, int $limit): ?int
    {
        $sql = $this->wpdb->prepare(
            VoteQueries::consumeSlot($this->tables->voters()),
            gmdate('Y-m-d H:i:s'),
            $voterId,
            $limit
        );
        $updated = $this->wpdb->query($sql);
        if ($updated !== 1) {
            return null;
        }

        $used = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT votes_used FROM {$this->tables->voters()} WHERE id = %d",
                $voterId
            )
        );

        return $used === null ? null : (int) $used;
    }

    public function markVerified(int $voterId, string $verifiedAt): void
    {
        $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->tables->voters()} SET verified_at = %s, updated_at = %s WHERE id = %d AND verified_at IS NULL",
                $verifiedAt,
                $verifiedAt,
                $voterId
            )
        );
    }

    public function touch(int $voterId, string $ipHash): void
    {
        $this->wpdb->update(
            $this->tables->voters(),
            [
                'ip_hash' => $ipHash,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ],
            ['id' => $voterId],
            ['%s', '%s'],
            ['%d']
        );
    }

    /**
     * @param array<string,mixed> $row
     */
    private function map(array $row): Voter
    {
        $verified = $row['verified_at'] ?? null;
        $verifiedAt = is_string($verified) && $verified !== '' && $verified !== '0000-00-00 00:00:00'
            ? $verified
            : null;

        return new Voter(
            (int) $row['id'],
            (string) $row['email_normalized'],
            (string) $row['email_original'],
            (int) $row['votes_used'],
            (int) $row['consent'] === 1,
            $verifiedAt,
            (string) ($row['ip_hash'] ?? '')
        );
    }

    private function resolve(?\wpdb $wpdb): \wpdb
    {
        if ($wpdb instanceof \wpdb) {
            return $wpdb;
        }

        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            throw new \RuntimeException('WordPress database is unavailable.');
        }

        return $wpdb;
    }
}
