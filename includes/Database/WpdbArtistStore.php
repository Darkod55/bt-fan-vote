<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\Artist;
use BlackTartan\FanVote\Voting\ArtistStore;
use BlackTartan\FanVote\Voting\DuplicateArtistException;

defined('ABSPATH') || exit;

final class WpdbArtistStore implements ArtistStore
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

    public function findById(int $id): ?Artist
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->tables->artists()} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );

        return is_array($row) ? $this->map($row) : null;
    }

    public function findByKey(string $key): ?Artist
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->tables->artists()} WHERE name_key = %s",
                $key
            ),
            ARRAY_A
        );

        return is_array($row) ? $this->map($row) : null;
    }

    public function insert(
        string $name,
        string $nameKey,
        string $genre,
        string $status,
        string $source,
        ?int $nominatedBy,
        ?string $pageUrl = null,
    ): Artist {
        $saved = $this->wpdb->insert(
            $this->tables->artists(),
            [
                'name' => $name,
                'name_key' => $nameKey,
                'genre' => $genre,
                'status' => $status,
                'source' => $source,
                'nominated_by' => $nominatedBy,
                'page_url' => $pageUrl ?? '',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );

        if ($saved === false) {
            if (stripos((string) $this->wpdb->last_error, 'Duplicate') !== false) {
                throw new DuplicateArtistException($nameKey);
            }
            throw new \RuntimeException('Could not save the artist.');
        }

        $artist = $this->findById((int) $this->wpdb->insert_id);
        if (!$artist instanceof Artist) {
            throw new \RuntimeException('Could not reload the artist.');
        }

        return $artist;
    }

    public function published(): array
    {
        $rows = $this->wpdb->get_results(
            "SELECT * FROM {$this->tables->artists()} WHERE status = 'published' ORDER BY name ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }

        $artists = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $artists[] = $this->map($row);
            }
        }

        return $artists;
    }

    public function candidates(): array
    {
        $rows = $this->wpdb->get_results(
            "SELECT * FROM {$this->tables->artists()} WHERE status IN ('published', 'review') ORDER BY name ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }

        $artists = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $artists[] = $this->map($row);
            }
        }

        return $artists;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function map(array $row): Artist
    {
        $nominatedBy = $row['nominated_by'] ?? null;
        $pageUrl = $row['page_url'] ?? null;

        return new Artist(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['name_key'],
            (string) $row['genre'],
            (string) $row['status'],
            (string) $row['source'],
            $nominatedBy === null || $nominatedBy === '' ? null : (int) $nominatedBy,
            is_string($pageUrl) && $pageUrl !== '' ? $pageUrl : null,
            (int) ($row['seed_votes'] ?? 0)
        );
    }
}
