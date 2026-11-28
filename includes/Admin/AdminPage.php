<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Admin;

use BlackTartan\FanVote\Artists\MatchThresholds;
use BlackTartan\FanVote\Artists\NameMatch;
use BlackTartan\FanVote\Cron\DigestCron;
use BlackTartan\FanVote\Database\TableNames;
use BlackTartan\FanVote\Mail\ApprovalMailer;
use BlackTartan\FanVote\Mail\DigestRecipient;
use BlackTartan\FanVote\Mail\DigestSchedule;
use BlackTartan\FanVote\Voting\ApprovedSeed;
use BlackTartan\FanVote\Voting\Artist;
use BlackTartan\FanVote\Voting\LeaderboardCache;

defined('ABSPATH') || exit;

/**
 * Minimal campaign desk: vote totals, moderation, and CSV export.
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
        add_action('admin_post_bt_fan_vote_merge', [$this, 'mergeArtist']);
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
        $notificationEmail = (string) ($settings['notification_email'] ?? '');
        $digestTime = DigestSchedule::normaliseTime((string) ($settings['digest_time'] ?? '20:00'));

        $voterCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables->voters()}");
        $voteCount = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables->votes()} WHERE status = 'counted' AND (expires_at IS NULL OR expires_at > %s)",
                gmdate('Y-m-d H:i:s')
            )
        );
        $slotsUsed = (int) $wpdb->get_var("SELECT COALESCE(SUM(votes_used), 0) FROM {$tables->voters()}");

        $artists = $wpdb->get_results(
            "SELECT * FROM {$tables->artists()} ORDER BY FIELD(status, 'review', 'published', 'hidden'), name ASC",
            ARRAY_A
        );
        $countRows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT artist_id, COUNT(*) AS n
                FROM {$tables->votes()}
                WHERE status = 'counted' AND (expires_at IS NULL OR expires_at > %s)
                GROUP BY artist_id",
                gmdate('Y-m-d H:i:s')
            ),
            ARRAY_A
        );

        $totals = [];
        if (is_array($countRows)) {
            foreach ($countRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $totals[(int) $row['artist_id']] = (int) $row['n'];
            }
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('You Pick The Lineup', 'bt-fan-vote') . '</h1>';
        if (isset($_GET['mailed']) && $_GET['mailed'] === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Approved. The fan who nominated them has been emailed a link to the page.', 'bt-fan-vote') . '</p></div>';
        } elseif (isset($_GET['mailed']) && $_GET['mailed'] === '0') {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Approved, but the email to the nominator could not be sent.', 'bt-fan-vote') . '</p></div>';
        } elseif (isset($_GET['merged'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Votes moved onto the existing artist. The duplicate stays in the audit trail as hidden.', 'bt-fan-vote') . '</p></div>';
        } elseif (isset($_GET['email']) && $_GET['email'] === 'invalid') {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('That notification email is not valid. The previous address was kept.', 'bt-fan-vote') . '</p></div>';
        } elseif (isset($_GET['updated'])) {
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
            'Votes count after the fan confirms their email. Hidden artists leave the public leaderboard; their rows stay in the audit trail.',
            'bt-fan-vote'
        ) . '</p>';

        echo '<p>';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bt_fan_vote_export_voters'), 'bt_fan_vote_export_voters')) . '">' . esc_html__('Export voters CSV', 'bt-fan-vote') . '</a> ';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bt_fan_vote_export_votes'), 'bt_fan_vote_export_votes')) . '">' . esc_html__('Export votes CSV', 'bt-fan-vote') . '</a>';
        echo '</p>';

        echo '<h2>' . esc_html__('Artists', 'bt-fan-vote') . '</h2>';
        echo '<p class="description">' . esc_html__(
            'New nominations stay off the public board until you approve them. Approving emails the fan who submitted the name, with a link back to the page.',
            'bt-fan-vote'
        ) . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Artist', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Status', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Source', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Votes', 'bt-fan-vote') . '</th>';
        echo '<th>' . esc_html__('Moderate', 'bt-fan-vote') . '</th>';
        echo '</tr></thead><tbody>';

        $catalog = $this->catalog($artists);
        if (!is_array($artists) || $artists === []) {
            echo '<tr><td colspan="5">' . esc_html__('No artists yet.', 'bt-fan-vote') . '</td></tr>';
        } else {
            foreach ($artists as $artist) {
                if (!is_array($artist)) {
                    continue;
                }
                $id = (int) $artist['id'];
                $status = (string) $artist['status'];
                echo '<tr>';
                echo '<td><strong>' . esc_html((string) $artist['name']) . '</strong><br><span class="description">' . esc_html((string) $artist['genre']) . '</span>';
                if ($status === 'review') {
                    $hint = $this->duplicateHint((string) $artist['name'], $id, $catalog);
                    if ($hint !== null) {
                        echo '<br><span class="description">' . esc_html(sprintf(
                            /* translators: %s: existing artist name */
                            __('Possible duplicate of %s', 'bt-fan-vote'),
                            $hint['name']
                        )) . '</span>';
                    }
                }
                echo '</td>';
                echo '<td>' . esc_html($status) . '</td>';
                echo '<td>' . esc_html((string) $artist['source']) . '</td>';
                $shownVotes = (int) ($totals[$id] ?? 0) + (int) ($artist['seed_votes'] ?? 0);
                echo '<td>' . esc_html((string) $shownVotes) . '</td>';
                echo '<td>';
                if ($status === 'review') {
                    $this->statusButton($id, 'published', __('Approve', 'bt-fan-vote'), 'button button-primary');
                    echo ' ';
                    $this->statusButton($id, 'hidden', __('Reject', 'bt-fan-vote'), 'button');
                    $hint = $this->duplicateHint((string) $artist['name'], $id, $catalog);
                    if ($hint !== null) {
                        echo ' ';
                        $this->mergeButton($id, (int) $hint['id'], (string) $hint['name']);
                    }
                } else {
                    $next = $status === 'published' ? 'hidden' : 'published';
                    $label = $status === 'published' ? __('Hide', 'bt-fan-vote') : __('Show', 'bt-fan-vote');
                    $this->statusButton($id, $next, $label, 'button');
                }
                echo '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table>';

        echo '<h2>' . esc_html__('Notifications', 'bt-fan-vote') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('bt_fan_vote_save_settings');
        echo '<input type="hidden" name="action" value="bt_fan_vote_save_settings">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="bt-fan-vote-notification-email">' . esc_html__('Notification email', 'bt-fan-vote') . '</label></th><td>';
        echo '<input type="email" class="regular-text" id="bt-fan-vote-notification-email" name="notification_email" value="' . esc_attr($notificationEmail) . '" placeholder="' . esc_attr((string) get_option('admin_email')) . '">';
        echo '<p class="description">' . esc_html__('Daily digest of names waiting for review. Leave this empty to use the WordPress admin email.', 'bt-fan-vote') . '</p>';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="bt-fan-vote-digest-time">' . esc_html__('Send time', 'bt-fan-vote') . '</label></th><td>';
        echo '<input type="time" id="bt-fan-vote-digest-time" name="digest_time" value="' . esc_attr($digestTime) . '" required>';
        echo '<p class="description">' . esc_html__('Site timezone. WordPress cron runs when someone visits the site, so a quiet site can miss the clock. A server cron that runs wp cron event run --due-now every 5 to 15 minutes, with DISABLE_WP_CRON set, keeps the time.', 'bt-fan-vote') . '</p>';
        echo '</td></tr></tbody></table>';
        echo '<h2>' . esc_html__('Uninstall', 'bt-fan-vote') . '</h2>';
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
        $rawEmail = isset($_POST['notification_email']) ? sanitize_text_field(wp_unslash((string) $_POST['notification_email'])) : '';
        $invalidEmail = $rawEmail !== '' && !DigestRecipient::valid($rawEmail);
        if (!$invalidEmail) {
            $settings['notification_email'] = $rawEmail;
        }
        $rawTime = isset($_POST['digest_time']) ? sanitize_text_field(wp_unslash((string) $_POST['digest_time'])) : '20:00';
        $settings['digest_time'] = DigestSchedule::normaliseTime($rawTime);
        update_option('bt_fan_vote_settings', $settings, false);
        DigestCron::reschedule();
        $this->back($invalidEmail ? ['email' => 'invalid'] : []);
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
        $previous = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$tables->artists()} WHERE id = %d",
            $artistId
        ));
        $wpdb->update(
            $tables->artists(),
            ['status' => $status],
            ['id' => $artistId],
            ['%s'],
            ['%d']
        );
        $this->cache->invalidate();

        $args = [];
        if ($previous === 'review' && $status === 'published') {
            ApprovedSeed::grant($wpdb, $tables->artists(), $artistId);
            $this->cache->invalidate();
            $sent = (new ApprovalMailer())->notify($artistId);
            $args['mailed'] = $sent ? '1' : '0';
        }
        $this->back($args);
    }

    /**
     * @param array<int,mixed> $rows
     * @return list<Artist>
     */
    private function catalog(array $rows): array
    {
        $catalog = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !in_array((string) ($row['status'] ?? ''), ['published', 'review'], true)) {
                continue;
            }
            $nominatedBy = $row['nominated_by'] ?? null;
            $catalog[] = new Artist(
                (int) $row['id'],
                (string) $row['name'],
                (string) ($row['name_key'] ?? ''),
                (string) ($row['genre'] ?? ''),
                (string) $row['status'],
                (string) ($row['source'] ?? ''),
                $nominatedBy === null || $nominatedBy === '' ? null : (int) $nominatedBy
            );
        }

        return $catalog;
    }

    /**
     * @param list<Artist> $catalog
     * @return array{id:int,name:string,status:string,distance:int}|null
     */
    private function duplicateHint(string $name, int $id, array $catalog): ?array
    {
        $hits = (new NameMatch(MatchThresholds::fromFilters()))->suggest($name, $catalog);
        foreach ($hits as $hit) {
            if ($hit['id'] !== $id) {
                return $hit;
            }
        }

        return null;
    }

    private function mergeButton(int $sourceId, int $targetId, string $targetName): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">';
        wp_nonce_field('bt_fan_vote_merge_' . $sourceId);
        echo '<input type="hidden" name="action" value="bt_fan_vote_merge">';
        echo '<input type="hidden" name="artist_id" value="' . esc_attr((string) $sourceId) . '">';
        echo '<input type="hidden" name="target_id" value="' . esc_attr((string) $targetId) . '">';
        echo '<button type="submit" class="button">' . esc_html(sprintf(
            /* translators: %s: existing artist name */
            __('Merge into %s', 'bt-fan-vote'),
            $targetName
        )) . '</button>';
        echo '</form>';
    }

    public function mergeArtist(): void
    {
        $sourceId = absint($_POST['artist_id'] ?? 0);
        $targetId = absint($_POST['target_id'] ?? 0);
        $this->guard('bt_fan_vote_merge_' . $sourceId);
        if ($sourceId < 1 || $targetId < 1 || $sourceId === $targetId) {
            $this->back();
        }

        global $wpdb;
        $tables = new TableNames($wpdb->prefix);
        $source = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$tables->artists()} WHERE id = %d",
            $sourceId
        ));
        $target = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$tables->artists()} WHERE id = %d",
            $targetId
        ));
        if ($source !== 'review' || !in_array($target, ['published', 'review'], true)) {
            $this->back();
        }

        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables->votes()} SET artist_id = %d WHERE artist_id = %d",
            $targetId,
            $sourceId
        ));
        $wpdb->update(
            $tables->artists(),
            ['status' => 'hidden'],
            ['id' => $sourceId, 'status' => 'review'],
            ['%s'],
            ['%d', '%s']
        );
        $this->cache->invalidate();
        $this->back(['merged' => '1']);
    }

    private function statusButton(int $artistId, string $status, string $label, string $class): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">';
        wp_nonce_field('bt_fan_vote_artist_status_' . $artistId);
        echo '<input type="hidden" name="action" value="bt_fan_vote_artist_status">';
        echo '<input type="hidden" name="artist_id" value="' . esc_attr((string) $artistId) . '">';
        echo '<input type="hidden" name="status" value="' . esc_attr($status) . '">';
        echo '<button type="submit" class="' . esc_attr($class) . '">' . esc_html($label) . '</button>';
        echo '</form>';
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
            $header = ['id', 'voter_id', 'email_normalized', 'artist_id', 'artist_name', 'status', 'is_nomination', 'created_at', 'expires_at'];
            $rows = $wpdb->get_results(
                "SELECT v.id, v.voter_id, voters.email_normalized, v.artist_id, artists.name AS artist_name,
                    v.status, v.is_nomination, v.created_at, v.expires_at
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

    /**
     * @param array<string,string> $args
     */
    private function back(array $args = []): void
    {
        wp_safe_redirect(add_query_arg(
            array_merge(['page' => 'bt-fan-vote', 'updated' => '1'], $args),
            admin_url('admin.php')
        ));
        exit;
    }
}
