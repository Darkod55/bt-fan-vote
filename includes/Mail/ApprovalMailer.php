<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

use BlackTartan\FanVote\Database\TableNames;

defined('ABSPATH') || exit;

/**
 * Emails the fan who submitted a nomination once an admin approves it.
 * A failed send does not undo the approval.
 */
final class ApprovalMailer
{
    public function notify(int $artistId): bool
    {
        $row = $this->nomination($artistId);
        if ($row === null) {
            return false;
        }

        $to = (string) $row['email_original'];
        if (!function_exists('is_email') || !is_email($to)) {
            return false;
        }

        $home = function_exists('home_url') ? (string) home_url('/') : '/';
        $url = ReturnUrl::clean((string) $row['page_url'], $home);
        $artist = (string) $row['name'];
        $siteName = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Black Tartan';
        if ($siteName === '') {
            $siteName = 'Black Tartan';
        }

        $subject = sprintf(
            /* translators: 1: artist name, 2: site name */
            __('%1$s is on the lineup — %2$s', 'bt-fan-vote'),
            $artist,
            $siteName
        );
        $subject = $this->filterString('bt_fan_vote_approval_mail_subject', $subject, $to, $url, $artist);
        $text = $this->filterString(
            'bt_fan_vote_approval_mail_text',
            ApprovalMessage::text($artist, $url, $siteName),
            $to,
            $url,
            $artist
        );
        $html = $this->filterString(
            'bt_fan_vote_approval_mail_html',
            ApprovalMessage::html($artist, $url, $siteName),
            $to,
            $url,
            $artist
        );

        $fromAddress = $this->fromAddress();
        $fromName = $this->fromName($siteName);
        $callback = static function (object $phpmailer) use ($fromAddress, $fromName, $text): void {
            if (method_exists($phpmailer, 'setFrom')) {
                $phpmailer->setFrom($fromAddress, $fromName, false);
            }
            if (property_exists($phpmailer, 'AltBody')) {
                $phpmailer->AltBody = $text;
            }
        };

        if (function_exists('add_action')) {
            add_action('phpmailer_init', $callback);
        }
        $sent = function_exists('wp_mail')
            ? wp_mail($to, $subject, $html, ['Content-Type: text/html; charset=UTF-8'])
            : false;
        if (function_exists('remove_action')) {
            remove_action('phpmailer_init', $callback);
        }

        return (bool) $sent;
    }

    /**
     * @return array{name:string,page_url:string,email_original:string}|null
     */
    private function nomination(int $artistId): ?array
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            return null;
        }

        $tables = new TableNames($wpdb->prefix);
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT artists.name, artists.page_url, voters.email_original
                FROM {$tables->artists()} artists
                INNER JOIN {$tables->voters()} voters ON voters.id = artists.nominated_by
                WHERE artists.id = %d",
                $artistId
            ),
            ARRAY_A
        );
        if (!is_array($row)) {
            return null;
        }

        return [
            'name' => (string) ($row['name'] ?? ''),
            'page_url' => (string) ($row['page_url'] ?? ''),
            'email_original' => (string) ($row['email_original'] ?? ''),
        ];
    }

    private function fromAddress(): string
    {
        $fallback = function_exists('get_option') ? (string) get_option('admin_email') : '';
        $filtered = $this->filterString('bt_fan_vote_mail_from_address', $fallback, '', '', '');
        if (function_exists('is_email') && is_email($filtered)) {
            return $filtered;
        }
        if (function_exists('is_email') && is_email($fallback)) {
            return $fallback;
        }

        return 'wordpress@localhost';
    }

    private function fromName(string $siteName): string
    {
        $filtered = $this->filterString('bt_fan_vote_mail_from_name', $siteName, '', '', '');

        return $filtered !== '' ? $filtered : $siteName;
    }

    private function filterString(string $hook, string $value, string $to, string $url, string $artist): string
    {
        if (!function_exists('apply_filters')) {
            return $value;
        }
        $filtered = apply_filters($hook, $value, $to, $url, $artist);

        return is_string($filtered) ? $filtered : $value;
    }
}
