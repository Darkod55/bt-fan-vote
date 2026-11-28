<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Sends the magic link with wp_mail. Subject, bodies, and From are filterable.
 * Delivery still depends on the site's SMTP plugin.
 */
final class MagicLinkMailer implements LinkMailer
{
    public function send(string $to, string $url): bool
    {
        $siteName = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Black Tartan';
        if ($siteName === '') {
            $siteName = 'Black Tartan';
        }

        $subject = sprintf(
            /* translators: %s: site name */
            __('Confirm your email to vote — %s', 'bt-fan-vote'),
            $siteName
        );
        $subject = $this->filterString('bt_fan_vote_mail_subject', $subject, $to, $url);

        $text = MagicLinkMessage::text($url, $siteName);
        $html = MagicLinkMessage::html($url, $siteName);
        $text = $this->filterString('bt_fan_vote_mail_text', $text, $to, $url);
        $html = $this->filterString('bt_fan_vote_mail_html', $html, $to, $url);

        $fromAddress = $this->fromAddress();
        $fromName = $this->fromName($siteName);

        if (function_exists('do_action')) {
            do_action('bt_fan_vote_magic_link_created', $url, $to);
        }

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

    private function fromAddress(): string
    {
        $fallback = function_exists('get_option') ? (string) get_option('admin_email') : '';
        $filtered = $this->filterString('bt_fan_vote_mail_from_address', $fallback, '', '');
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
        $filtered = $this->filterString('bt_fan_vote_mail_from_name', $siteName, '', '');

        return $filtered !== '' ? $filtered : $siteName;
    }

    private function filterString(string $hook, string $value, string $to, string $url): string
    {
        if (!function_exists('apply_filters')) {
            return $value;
        }
        $filtered = apply_filters($hook, $value, $to, $url);

        return is_string($filtered) ? $filtered : $value;
    }
}
