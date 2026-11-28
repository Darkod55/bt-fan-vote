<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\UnitOfWork;

defined('ABSPATH') || exit;

/**
 * InnoDB transaction around the conditional vote update and the audit insert.
 */
final class WpdbUnitOfWork implements UnitOfWork
{
    private \wpdb $wpdb;

    public function __construct(?\wpdb $wpdb = null)
    {
        if (!$wpdb instanceof \wpdb) {
            global $wpdb;
        }
        if (!$wpdb instanceof \wpdb) {
            throw new \RuntimeException('WordPress database is unavailable.');
        }
        $this->wpdb = $wpdb;
    }

    public function transaction(callable $callback): mixed
    {
        $this->wpdb->query('START TRANSACTION');
        try {
            $result = $callback();
            $this->wpdb->query('COMMIT');

            return $result;
        } catch (\Throwable $error) {
            $this->wpdb->query('ROLLBACK');
            throw $error;
        }
    }
}
