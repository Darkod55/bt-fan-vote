<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Default magic-link copy. The mailer passes both versions through filters.
 */
final class MagicLinkMessage
{
    public static function text(string $url, string $siteName): string
    {
        return "Confirm your email to vote on {$siteName}.\n\n"
            . "Open this link on the device you want to vote from. It works once and expires in about 45 minutes.\n\n"
            . $url . "\n\n"
            . "If you did not ask for this, you can ignore the email.\n";
    }

    public static function html(string $url, string $siteName): string
    {
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safeName = htmlspecialchars($siteName, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<!doctype html><html><body style="margin:0;background:#101010;color:#fff;font-family:Poppins,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#101010;padding:32px 16px;">'
            . '<tr><td align="center"><table role="presentation" width="100%" style="max-width:520px;">'
            . '<tr><td style="color:#ffb51b;font-size:12px;letter-spacing:2px;font-weight:700;">' . $safeName . '</td></tr>'
            . '<tr><td style="font-size:28px;line-height:1.2;font-weight:700;padding:16px 0 8px;">Confirm your email to vote.</td></tr>'
            . '<tr><td style="color:#ddd;line-height:1.5;padding-bottom:24px;">The link works once and expires in about 45 minutes. It will bring you back to the lineup page.</td></tr>'
            . '<tr><td><a href="' . $safeUrl . '" style="display:inline-block;background:#ffb51b;color:#111;text-decoration:none;font-weight:700;padding:12px 18px;border-radius:8px;">Confirm and vote</a></td></tr>'
            . '<tr><td style="color:#aaa;font-size:13px;line-height:1.5;padding-top:24px;">Or copy this link:<br><a href="' . $safeUrl . '" style="color:#ffb51b;">' . $safeUrl . '</a></td></tr>'
            . '<tr><td style="color:#888;font-size:12px;padding-top:24px;">If you did not ask for this, you can ignore the email.</td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
