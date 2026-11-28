<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Mail\LoginToken;
use BlackTartan\FanVote\Mail\LoginTokenStore;

defined('ABSPATH') || exit;

final class WpdbLoginTokenStore implements LoginTokenStore
{
    private \wpdb $wpdb;

    private string $table;

    public function __construct(?\wpdb $wpdb = null)
    {
        if (!$wpdb instanceof \wpdb) {
            global $wpdb;
        }
        if (!$wpdb instanceof \wpdb) {
            throw new \RuntimeException('WordPress database is unavailable.');
        }
        $this->wpdb = $wpdb;
        $this->table = (new TableNames($this->wpdb->prefix))->loginTokens();
    }

    public function issue(int $voterId, string $tokenHash, string $returnUrl, string $expiresAt, string $now): LoginToken
    {
        $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->table} SET used_at = %s WHERE voter_id = %d AND used_at IS NULL",
                $now,
                $voterId
            )
        );

        $saved = $this->wpdb->insert(
            $this->table,
            [
                'voter_id' => $voterId,
                'token_hash' => $tokenHash,
                'return_url' => $returnUrl,
                'expires_at' => $expiresAt,
                'used_at' => null,
                'created_at' => $now,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s']
        );
        if ($saved === false) {
            throw new \RuntimeException('Could not save the login link.');
        }

        $token = $this->findByHash($tokenHash);
        if (!$token instanceof LoginToken) {
            throw new \RuntimeException('Could not reload the login link.');
        }

        return $token;
    }

    public function findByHash(string $tokenHash): ?LoginToken
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE token_hash = %s",
                $tokenHash
            ),
            ARRAY_A
        );

        return is_array($row) ? $this->map($row) : null;
    }

    public function claim(int $id, string $now): bool
    {
        $updated = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->table} SET used_at = %s WHERE id = %d AND used_at IS NULL AND expires_at > %s",
                $now,
                $id,
                $now
            )
        );

        return $updated === 1;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function map(array $row): LoginToken
    {
        $used = $row['used_at'] ?? null;

        return new LoginToken(
            (int) $row['id'],
            (int) $row['voter_id'],
            (string) $row['token_hash'],
            (string) $row['return_url'],
            (string) $row['expires_at'],
            is_string($used) && $used !== '' && $used !== '0000-00-00 00:00:00' ? $used : null
        );
    }
}
