<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Copy for the email sent when an admin approves a fan nomination.
 */
final class ApprovalMessage
{
    public static function text(string $artist, string $url, string $siteName): string
    {
        return "{$artist} is now on {$siteName}'s You Pick The Lineup. Your vote counts.\n\n"
            . "Open the page:\n"
            . $url . "\n";
    }

    public static function html(string $artist, string $url, string $siteName): string
    {
        $safeArtist = htmlspecialchars($artist, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safeName = htmlspecialchars($siteName, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<!doctype html><html><body style="margin:0;background:#101010;color:#fff;font-family:Poppins,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#101010;padding:32px 16px;">'
            . '<tr><td align="center"><table role="presentation" width="100%" style="max-width:520px;">'
            . '<tr><td style="color:#ffb51b;font-size:12px;letter-spacing:2px;font-weight:700;">' . $safeName . '</td></tr>'
            . '<tr><td style="font-size:28px;line-height:1.2;font-weight:700;padding:16px 0 8px;">' . $safeArtist . ' is on the lineup.</td></tr>'
            . '<tr><td style="color:#ddd;line-height:1.5;padding-bottom:24px;">Your vote counts. Open the page to see where they sit.</td></tr>'
            . '<tr><td><a href="' . $safeUrl . '" style="display:inline-block;background:#ffb51b;color:#111;text-decoration:none;font-weight:700;padding:12px 18px;border-radius:8px;">See the lineup</a></td></tr>'
            . '<tr><td style="color:#aaa;font-size:13px;line-height:1.5;padding-top:24px;">Or copy this link:<br><a href="' . $safeUrl . '" style="color:#ffb51b;">' . $safeUrl . '</a></td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
