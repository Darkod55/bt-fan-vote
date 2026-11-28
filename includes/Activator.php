<?php

declare(strict_types=1);

namespace BlackTartan\FanVote;

use BlackTartan\FanVote\Artists\ArtistNames;
use BlackTartan\FanVote\Artists\Catalog;
use BlackTartan\FanVote\Cron\DigestCron;
use BlackTartan\FanVote\Database\Schema;
use BlackTartan\FanVote\Database\TransientLeaderboardCache;

defined('ABSPATH') || exit;

/**
 * Creates the custom tables with dbDelta and seeds the six demo artists.
 */
final class Activator
{
    public static function activate(): void
    {
        self::install();
        DigestCron::reschedule();
    }

    public static function deactivate(): void
    {
        (new TransientLeaderboardCache())->invalidate();
        self::clearLegacyCityCache();
        DigestCron::clear();
    }

    /**
     * Safe to call more than once. Skips work when the schema version matches.
     */
    public static function maybeUpgrade(): void
    {
        $installed = get_option('bt_fan_vote_db_version');
        if ($installed === BT_FAN_VOTE_DB_VERSION && self::tablesExist()) {
            return;
        }

        self::install();
    }

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        self::dropLegacyCityColumn();
        self::addPageUrlColumn();
        self::addSeedVotesColumn();
        self::rekeyArtists();

        $charset = $wpdb->get_charset_collate();
        foreach (Schema::tableStatements($wpdb->prefix) as $sql) {
            dbDelta($sql . ' ' . $charset);
        }

        foreach (['bt_fan_voters', 'bt_fan_votes', 'bt_fan_artists'] as $suffix) {
            $table = $wpdb->prefix . $suffix;
            $wpdb->query("ALTER TABLE `{$table}` ENGINE=InnoDB");
        }

        self::seedArtists();
        self::clearLegacyCityCache();
        (new TransientLeaderboardCache())->invalidate();

        update_option('bt_fan_vote_db_version', BT_FAN_VOTE_DB_VERSION);
        if (get_option('bt_fan_vote_settings', null) === null) {
            add_option('bt_fan_vote_settings', ['drop_tables_on_uninstall' => false], '', false);
        }
    }

    private static function tablesExist(): bool
    {
        global $wpdb;

        $like = $wpdb->esc_like($wpdb->prefix . 'bt_fan_voters');
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));

        return is_string($found) && $found !== '';
    }

    /**
     * dbDelta does not remove columns. Schema 2 drops city; votes are global.
     * Local rows stay, without a city.
     */
    private static function dropLegacyCityColumn(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bt_fan_votes';
        $like = $wpdb->esc_like($table);
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        if (!is_string($found) || $found === '') {
            return;
        }

        $columns = $wpdb->get_results("SHOW COLUMNS FROM `{$table}`", ARRAY_A);
        $hasCity = false;
        if (is_array($columns)) {
            foreach ($columns as $column) {
                if (is_array($column) && ($column['Field'] ?? '') === 'city') {
                    $hasCity = true;
                    break;
                }
            }
        }
        if (!$hasCity) {
            return;
        }

        $indexes = $wpdb->get_results("SHOW INDEX FROM `{$table}`", ARRAY_A);
        $drop = [];
        if (is_array($indexes)) {
            foreach ($indexes as $index) {
                if (!is_array($index)) {
                    continue;
                }
                $name = (string) ($index['Key_name'] ?? '');
                if ($name === '' || $name === 'PRIMARY') {
                    continue;
                }
                if ((string) ($index['Column_name'] ?? '') === 'city' && preg_match('/^[A-Za-z0-9_]+$/', $name) === 1) {
                    $drop[$name] = true;
                }
            }
        }
        foreach (array_keys($drop) as $name) {
            $wpdb->query("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
        }
        $wpdb->query("ALTER TABLE `{$table}` DROP COLUMN `city`");
    }

    /**
     * Schema 4 remembers the page a nomination was submitted from, so the
     * approval email can link back there. dbDelta is not relied on to add it.
     */
    private static function addPageUrlColumn(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bt_fan_artists';
        $like = $wpdb->esc_like($table);
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        if (!is_string($found) || $found === '') {
            return;
        }

        $columns = $wpdb->get_results("SHOW COLUMNS FROM `{$table}`", ARRAY_A);
        if (!is_array($columns)) {
            return;
        }
        foreach ($columns as $column) {
            if (is_array($column) && ($column['Field'] ?? '') === 'page_url') {
                return;
            }
        }

        $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `page_url` varchar(500) NOT NULL DEFAULT '' AFTER `nominated_by`");
    }

    /**
     * Schema 6 stores the opening tally given to a nomination when it is approved.
     */
    private static function addSeedVotesColumn(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bt_fan_artists';
        $like = $wpdb->esc_like($table);
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        if (!is_string($found) || $found === '') {
            return;
        }

        $columns = $wpdb->get_results("SHOW COLUMNS FROM `{$table}`", ARRAY_A);
        if (!is_array($columns)) {
            return;
        }
        foreach ($columns as $column) {
            if (is_array($column) && ($column['Field'] ?? '') === 'seed_votes') {
                return;
            }
        }

        $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `seed_votes` smallint(5) unsigned NOT NULL DEFAULT 0 AFTER `page_url`");
    }

    /**
     * name_key is the normalised duplicate key. Existing rows keep the old
     * lowercase key until this runs. A row is left alone when the new key
     * already belongs to another artist.
     */
    private static function rekeyArtists(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bt_fan_artists';
        $like = $wpdb->esc_like($table);
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        if (!is_string($found) || $found === '') {
            return;
        }

        $rows = $wpdb->get_results("SELECT id, name, name_key FROM `{$table}`", ARRAY_A);
        if (!is_array($rows)) {
            return;
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) $row['id'];
            $key = ArtistNames::key((string) $row['name']);
            if ($key === '' || $key === (string) $row['name_key']) {
                continue;
            }
            $taken = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE name_key = %s AND id != %d",
                $key,
                $id
            ));
            if ($taken !== null) {
                continue;
            }
            $wpdb->update($table, ['name_key' => $key], ['id' => $id], ['%s'], ['%d']);
        }
    }

    /**
     * Schema 1 cached one transient per city. Those keys are unused now.
     */
    private static function clearLegacyCityCache(): void
    {
        if (!function_exists('delete_transient')) {
            return;
        }
        foreach (['Aberdeen', 'Dundee', 'Edinburgh', 'Glasgow', 'Inverness', 'Perth'] as $city) {
            delete_transient('bt_fv_lb_' . md5($city));
        }
    }

    private static function seedArtists(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bt_fan_artists';
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
        if ($count > 0) {
            return;
        }

        $now = gmdate('Y-m-d H:i:s');
        foreach (Catalog::definitions() as $artist) {
            $wpdb->insert(
                $table,
                [
                    'name' => $artist['name'],
                    'name_key' => ArtistNames::key($artist['name']),
                    'genre' => $artist['genre'],
                    'status' => 'published',
                    'source' => 'seed',
                    'nominated_by' => null,
                    'created_at' => $now,
                ],
                ['%s', '%s', '%s', '%s', '%s', '%d', '%s']
            );
        }
    }
}
