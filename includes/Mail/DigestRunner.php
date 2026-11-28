<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

use BlackTartan\FanVote\Database\TableNames;

defined('ABSPATH') || exit;

/**
 * Loads waiting nominations and sends the daily digest through wp_mail.
 */
final class DigestRunner
{
    public const LAST_SENT_OPTION = 'bt_fan_vote_digest_last_sent';

    public function run(?\DateTimeImmutable $now = null): bool
    {
        $zone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $now ??= new \DateTimeImmutable('now', $zone);
        $now = $now->setTimezone($zone);

        $settings = get_option('bt_fan_vote_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }
        $recipient = DigestRecipient::resolve(
            (string) ($settings['notification_email'] ?? ''),
            function_exists('get_option') ? (string) get_option('admin_email') : ''
        );
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('bt_fan_vote_digest_recipient', $recipient);
            $recipient = is_string($filtered) ? $filtered : $recipient;
        }

        $waiting = $this->waiting($zone);
        $siteName = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Black Tartan';
        if ($siteName === '') {
            $siteName = 'Black Tartan';
        }
        $reviewUrl = function_exists('admin_url') ? admin_url('admin.php?page=bt-fan-vote') : '';
        $lastSent = (string) get_option(self::LAST_SENT_OPTION, '');

        $decision = (new PendingDigest())->decide(
            $waiting,
            $recipient,
            $reviewUrl,
            $siteName,
            $lastSent,
            $now,
            function (string $to, string $subject, string $text, string $html): bool {
                return $this->deliver($to, $subject, $text, $html);
            }
        );
        if ($decision['lastSent'] !== $lastSent) {
            update_option(self::LAST_SENT_OPTION, $decision['lastSent'], false);
        }

        return $decision['send'];
    }

    /**
     * @return list<array{name:string,votes:int,submitted:string}>
     */
    private function waiting(\DateTimeZone $zone): array
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            return [];
        }

        $tables = new TableNames($wpdb->prefix);
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT artists.name, artists.created_at, COUNT(votes.id) AS votes
                FROM {$tables->artists()} artists
                LEFT JOIN {$tables->votes()} votes
                  ON votes.artist_id = artists.id
                 AND votes.status = 'counted'
                 AND (votes.expires_at IS NULL OR votes.expires_at > %s)
                WHERE artists.status = 'review'
                GROUP BY artists.id, artists.name, artists.created_at
                ORDER BY artists.created_at ASC",
                gmdate('Y-m-d H:i:s')
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }

        $waiting = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $created = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['created_at'], new \DateTimeZone('UTC'));
            $submitted = $created instanceof \DateTimeImmutable
                ? $created->setTimezone($zone)->format('Y-m-d H:i')
                : (string) $row['created_at'];
            $waiting[] = [
                'name' => (string) $row['name'],
                'votes' => (int) $row['votes'],
                'submitted' => $submitted,
            ];
        }

        return $waiting;
    }

    private function deliver(string $to, string $subject, string $text, string $html): bool
    {
        if (function_exists('apply_filters')) {
            $subject = $this->filtered('bt_fan_vote_digest_subject', $subject, $to);
            $text = $this->filtered('bt_fan_vote_digest_text', $text, $to);
            $html = $this->filtered('bt_fan_vote_digest_html', $html, $to);
        }
        if (!function_exists('wp_mail') || !DigestRecipient::valid($to)) {
            return false;
        }

        $callback = static function (object $phpmailer) use ($text): void {
            if (property_exists($phpmailer, 'AltBody')) {
                $phpmailer->AltBody = $text;
            }
        };
        if (function_exists('add_action')) {
            add_action('phpmailer_init', $callback);
        }
        $sent = wp_mail($to, $subject, $html, ['Content-Type: text/html; charset=UTF-8']);
        if (function_exists('remove_action')) {
            remove_action('phpmailer_init', $callback);
        }

        return (bool) $sent;
    }

    private function filtered(string $hook, string $value, string $to): string
    {
        $filtered = apply_filters($hook, $value, $to);

        return is_string($filtered) ? $filtered : $value;
    }
}
