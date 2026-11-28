<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * The daily review email. An empty queue sends nothing.
 */
final class DigestMessage
{
    /**
     * @param list<array{name:string,votes:int,submitted:string}> $rows
     */
    public static function shouldSend(array $rows): bool
    {
        return $rows !== [];
    }

    public static function subject(int $count, string $siteName): string
    {
        if ($count === 1) {
            return '1 artist is waiting for review — ' . $siteName;
        }

        return $count . ' artists are waiting for review — ' . $siteName;
    }

    /**
     * @param list<array{name:string,votes:int,submitted:string}> $rows
     */
    public static function text(array $rows, string $reviewUrl, string $siteName): string
    {
        $count = count($rows);
        $lines = self::subject($count, $siteName) . "\n\n";
        foreach ($rows as $row) {
            $votes = (int) $row['votes'];
            $voteLabel = $votes === 1 ? '1 vote' : $votes . ' votes';
            $lines .= $row['name'] . ' — ' . $voteLabel . ', submitted ' . $row['submitted'] . "\n";
        }
        $lines .= "\nReview them:\n" . $reviewUrl . "\n";

        return $lines;
    }

    /**
     * @param list<array{name:string,votes:int,submitted:string}> $rows
     */
    public static function html(array $rows, string $reviewUrl, string $siteName): string
    {
        $safeUrl = htmlspecialchars($reviewUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safeName = htmlspecialchars($siteName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $items = '';
        foreach ($rows as $row) {
            $votes = (int) $row['votes'];
            $voteLabel = $votes === 1 ? '1 vote' : $votes . ' votes';
            $items .= '<li style="margin:0 0 8px;">'
                . htmlspecialchars((string) $row['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . ' <span style="color:#bbb;">— ' . $voteLabel . ', submitted '
                . htmlspecialchars((string) $row['submitted'], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . '</span></li>';
        }

        return '<!doctype html><html><body style="margin:0;background:#101010;color:#fff;font-family:Poppins,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#101010;padding:32px 16px;">'
            . '<tr><td align="center"><table role="presentation" width="100%" style="max-width:520px;">'
            . '<tr><td style="color:#ffb51b;font-size:12px;letter-spacing:2px;font-weight:700;">' . $safeName . '</td></tr>'
            . '<tr><td style="font-size:28px;line-height:1.2;font-weight:700;padding:16px 0 8px;">'
            . htmlspecialchars(self::subject(count($rows), $siteName), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            . '</td></tr>'
            . '<tr><td><ul style="padding-left:18px;color:#fff;line-height:1.5;">' . $items . '</ul></td></tr>'
            . '<tr><td style="padding-top:16px;"><a href="' . $safeUrl . '" style="display:inline-block;background:#ffb51b;color:#111;text-decoration:none;font-weight:700;padding:12px 18px;border-radius:8px;">Review nominations</a></td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
