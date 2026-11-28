<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * DNS lookup used by the mail-host check.
 *
 * If the host has no DNS functions at all, the check fails open so a locked-down
 * PHP build cannot lock every fan out. A lookup that returns no records fails closed.
 */
final class CheckdnsrrResolver implements DnsResolver
{
    public function hasMailExchange(string $domain): bool
    {
        $domain = strtolower(rtrim(trim($domain), '.'));
        if ($domain === '' || str_contains($domain, '..') || str_starts_with($domain, '.')) {
            return false;
        }
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $domain) !== 1) {
            return false;
        }
        if (!function_exists('checkdnsrr')) {
            return true;
        }

        if (@checkdnsrr($domain, 'MX')) {
            return true;
        }
        if (@checkdnsrr($domain, 'A')) {
            return true;
        }

        return (bool) @checkdnsrr($domain, 'AAAA');
    }
}
