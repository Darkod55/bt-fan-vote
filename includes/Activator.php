<?php

declare(strict_types=1);

namespace BlackTartan\FanVote;

use BlackTartan\FanVote\Artists\ArtistNames;
use BlackTartan\FanVote\Artists\Catalog;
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
    }

    public static function deactivate(): void
    {
        (new TransientLeaderboardCache())->invalidate(null);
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

        $charset = $wpdb->get_charset_collate();
        foreach (Schema::tableStatements($wpdb->prefix) as $sql) {
            dbDelta($sql . ' ' . $charset);
        }

        foreach (['bt_fan_voters', 'bt_fan_votes', 'bt_fan_artists'] as $suffix) {
            $table = $wpdb->prefix . $suffix;
            $wpdb->query("ALTER TABLE `{$table}` ENGINE=InnoDB");
        }

        self::seedArtists();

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
