<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Keeps a magic-link return path on this site, and strips verification query args.
 */
final class ReturnUrl
{
    public static function clean(string $candidate, string $home): string
    {
        $homeParts = parse_url($home);
        $homeHost = strtolower((string) (is_array($homeParts) ? ($homeParts['host'] ?? '') : ''));
        $parts = parse_url(trim($candidate));
        if ($homeHost === '' || !is_array($parts) || !isset($parts['host'])) {
            return $home;
        }

        $host = strtolower((string) $parts['host']);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($host !== $homeHost || !in_array($scheme, ['http', 'https'], true)) {
            return $home;
        }

        $query = [];
        if (isset($parts['query']) && is_string($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        unset($query['bt_fv_token'], $query['bt_fv_link'], $query['bt_fv_verified']);

        $rebuilt = $scheme . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $rebuilt .= ':' . (int) $parts['port'];
        }
        $rebuilt .= is_string($parts['path'] ?? null) && $parts['path'] !== '' ? $parts['path'] : '/';
        if ($query !== []) {
            $rebuilt .= '?' . http_build_query($query);
        }

        return $rebuilt;
    }
}
