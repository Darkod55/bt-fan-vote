<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Admin;

use BlackTartan\FanVote\Cities;
use BlackTartan\FanVote\Database\TableNames;
use BlackTartan\FanVote\Voting\LeaderboardCache;

defined('ABSPATH') || exit;

/**
 * Minimal campaign desk: totals per city, moderation, and CSV export.
 */
final class AdminPage
{
    public function __construct(private LeaderboardCache $cache)
    {
    }

    public function hooks(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_bt_fan_vote_save_settings', [$this, 'saveSettings']);
        add_action('admin_post_bt_fan_vote_artist_status', [$this, 'setArtistStatus']);
        add_action('admin_post_bt_fan_vote_export_voters', [$this, 'exportVoters']);
        add_action('admin_post_bt_fan_vote_export_votes', [$this, 'exportVotes']);
        add_filter('plugin_action_links_' . plugin_basename(BT_FAN_VOTE_FILE), [$this, 'actionLinks']);
    }

    /**
     * @param list<string> $links
     * @return list<string>
     */
    public function actionLinks(array $links): array
    {
        $url = admin_url('admin.php?page=bt-fan-vote');
        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Fan vote', 'bt-fan-vote') . '</a>');

        return $links;
    }

    public function menu(): void
    {
        add_menu_page(
            __('Fan vote', 'bt-fan-vote'),
            __('Fan vote', 'bt-fan-vote'),
            'manage_options',
            'bt-fan-vote',
            [$this, 'render'],
            'dashicons-playlist-audio',
            58
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        global $wpdb;
        $tables = new TableNames($wpdb->prefix);
        $settings = get_option('bt_fan_vote_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }
        $drop = !empty($settings['drop_tables_on_uninstall']);

        $voterCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables->voters()}");
        $voteCount = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables->votes()} WHERE status = 'counted' AND (expires_at IS NULL OR expires_at > %s)",
                gmdate('Y-m-d H:i:s')
            )
        );
        $slotsUsed = (int) $wpdb->get_var("SELECT COALESCE(SUM(votes_used), 0) FROM {$tables->voters()}");

        $artists = $wpdb->get_results("SELECT * FROM {$tables->artists()} ORDER BY status ASC, name ASC", ARRAY_A);
        $countRows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT artist_id, city, COUNT(*) AS n
                FROM {$tables->votes()}
                WHERE status = 'counted' AND (expires_at IS NULL OR expires_at > %s)
                GROUP BY artist_id, city",
                gmdate('Y-m-d H:i:s')
            ),
            ARRAY_A
        );

        $matrix = [];
        if (is_array($countRows)) {
            foreach ($countRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $matrix[(int) $row['artist_id']][(string) $row['city']] = (int) $row['n'];
            }
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('You Pick The Lineup', 'bt-fan-vote') . '</h1>';
        if (isset($_GET['updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Saved.', 'bt-fan-vote') . '</p></div>';
        }

        echo '<p>' . esc_html(sprintf(
            /* translators: 1: number of voters, 2: counted votes, 3: sum of votes_used */
            __('%1$d voters registered. %2$d counted votes. %3$d vote slots used.', 'bt-fan-vote'),
            $voterCount,
            $voteCount,
            $slotsUsed
        )) . '</p>';
        echo '<p class="description">' . esc_html__(
            'Phase 1 counts a vote as soon as it is cast. verified_at stays empty until confirmation email is added. Hidden artists leave the public leaderboard; their rows stay in the audit trail.',
            'bt-fan-vote'
        ) . '</p>';

        echo '<p>';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bt_fan_vote_export_voters'), 'bt_fan_vote_export_voters')) . '">' . esc_html__('Export voters CSV', 'bt-fan-vote') . '</a> ';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bt_fan_vote_export_votes'), 'bt_fan_vote_export_votes')) . '">' . esc_html__('Export votes CSV', 'bt-fan-vote') . '</a>';
        echo '</p>';

        echo '<h2>' . esc_html__('Artists', 'bt-fan-vote') . '</h2>';
        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Artist', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Status', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Source', 'bt-fan-vote') . '</th>';
        foreach (Cities::ALL as $city) {
            echo '<th>' . esc_html($city) . '</th>';
        }
        echo '<th>' . esc_html__('Total', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Moderate', 'bt-fan-vote') . '</th>';
        echo '</tr></thead><tbody>';

        if (!is_array($artists) || $artists === []) {
            echo '<tr><td colspan="' . esc_attr((string) (5 + count(Cities::ALL))) . '">' . esc_html__('No artists yet.', 'bt-fan-vote') . '</td></tr>';
        } else {
            foreach ($artists as $artist) {
                if (!is_array($artist)) {
                    continue;
                }
                $id = (int) $artist['id'];
                $status = (string) $artist['status'];
                $total = 0;
                echo '<tr>';
                echo '<td><strong>' . esc_html((string) $artist['name']) . '</strong><br><span class="description">' . esc_html((string) $artist['genre']) . '</span></td>';
                echo '<td>' . esc_html($status) . '</td>';
                echo '<td>' . esc_html((string) $artist['source']) . '</td>';
                foreach (Cities::ALL as $city) {
                    $n = $matrix[$id][$city] ?? 0;
                    $total += $n;
                    echo '<td>' . esc_html((string) $n) . '</td>';
                }
                echo '<td>' . esc_html((string) $total) . '</td>';
                echo '<td>';
                $next = $status === 'published' ? 'hidden' : 'published';
                $label = $status === 'published' ? __('Hide', 'bt-fan-vote') : __('Show', 'bt-fan-vote');
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('bt_fan_vote_artist_status_' . $id);
                echo '<input type="hidden" name="action" value="bt_fan_vote_artist_status">';
                echo '<input type="hidden" name="artist_id" value="' . esc_attr((string) $id) . '">';
                echo '<input type="hidden" name="status" value="' . esc_attr($next) . '">';
                echo '<button type="submit" class="button">' . esc_html($label) . '</button>';
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table>';

        echo '<h2>' . esc_html__('Uninstall', 'bt-fan-vote') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('bt_fan_vote_save_settings');
        echo '<input type="hidden" name="action" value="bt_fan_vote_save_settings">';
        echo '<label><input type="checkbox" name="drop_tables_on_uninstall" value="1"' . checked($drop, true, false) . '> ';
        echo esc_html__('Drop the voter, vote, and artist tables when this plugin is deleted.', 'bt-fan-vote');
        echo '</label>';
        echo '<p class="description">' . esc_html__(
            'Leave this off to keep the campaign if the plugin is removed. Turn it on and save before deleting the plugin if you want the tables removed. uninstall.php is what actually drops them.',
            'bt-fan-vote'
        ) . '</p>';
        submit_button(__('Save setting', 'bt-fan-vote'));
        echo '</form>';
        echo '</div>';
    }

    public function saveSettings(): void
    {
        $this->guard('bt_fan_vote_save_settings');
        $settings = get_option('bt_fan_vote_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }
        $settings['drop_tables_on_uninstall'] = !empty($_POST['drop_tables_on_uninstall']);
        update_option('bt_fan_vote_settings', $settings, false);
        $this->back();
    }

    public function setArtistStatus(): void
    {
        $artistId = absint($_POST['artist_id'] ?? 0);
        $this->guard('bt_fan_vote_artist_status_' . $artistId);
        $status = isset($_POST['status']) && $_POST['status'] === 'hidden' ? 'hidden' : 'published';
        if ($artistId < 1) {
            $this->back();
        }

        global $wpdb;
        $tables = new TableNames($wpdb->prefix);
        $wpdb->update(
            $tables->artists(),
            ['status' => $status],
            ['id' => $artistId],
            ['%s'],
            ['%d']
        );
        $this->cache->invalidate(null);
        $this->back();
    }

    public function exportVoters(): void
    {
        $this->export('voters');
    }

    public function exportVotes(): void
    {
        $this->export('votes');
    }

    private function export(string $kind): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to export this.', 'bt-fan-vote'), '', ['response' => 403]);
        }
        check_admin_referer('bt_fan_vote_export_' . $kind);

        global $wpdb;
        $tables = new TableNames($wpdb->prefix);
        if ($kind === 'voters') {
            $header = ['id', 'email_original', 'email_normalized', 'votes_used', 'consent', 'verified_at', 'ip_hash', 'created_at', 'updated_at'];
            $rows = $wpdb->get_results(
                "SELECT id, email_original, email_normalized, votes_used, consent, verified_at, ip_hash, created_at, updated_at
                FROM {$tables->voters()} ORDER BY id ASC",
                ARRAY_A
            );
        } else {
            $header = ['id', 'voter_id', 'email_normalized', 'artist_id', 'artist_name', 'city', 'status', 'is_nomination', 'created_at', 'expires_at'];
            $rows = $wpdb->get_results(
                "SELECT v.id, v.voter_id, voters.email_normalized, v.artist_id, artists.name AS artist_name,
                    v.city, v.status, v.is_nomination, v.created_at, v.expires_at
                FROM {$tables->votes()} v
                INNER JOIN {$tables->voters()} voters ON voters.id = v.voter_id
                INNER JOIN {$tables->artists()} artists ON artists.id = v.artist_id
                ORDER BY v.id ASC",
                ARRAY_A
            );
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bt-fan-' . $kind . '-' . gmdate('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        if ($out === false) {
            wp_die(esc_html__('Could not start the export.', 'bt-fan-vote'));
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header, ',', '"', '\\');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $line = [];
                foreach ($header as $column) {
                    $line[] = $this->csvCell((string) ($row[$column] ?? ''));
                }
                fputcsv($out, $line, ',', '"', '\\');
            }
        }
        fclose($out);
        exit;
    }

    private function csvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }

    private function guard(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'bt-fan-vote'), '', ['response' => 403]);
        }
        check_admin_referer($action);
    }

    private function back(): void
    {
        wp_safe_redirect(add_query_arg(
            ['page' => 'bt-fan-vote', 'updated' => '1'],
            admin_url('admin.php')
        ));
        exit;
    }
}
