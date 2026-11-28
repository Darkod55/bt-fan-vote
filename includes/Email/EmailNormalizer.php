<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * One inbox, one voter.
 *
 * Lowercases, strips +tags on every domain, and for Gmail also removes dots
 * and treats googlemail.com as gmail.com.
 */
final class EmailNormalizer
{
    public function normalize(string $email): ?string
    {
        $email = strtolower(trim($email));
        if ($email === '' || preg_match('/\s/', $email) === 1 || substr_count($email, '@') !== 1) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);
        $domain = rtrim($domain, '.');
        if ($local === '' || $domain === '' || str_contains($local, ' ') || str_contains($domain, ' ')) {
            return null;
        }

        if ($domain === 'googlemail.com') {
            $domain = 'gmail.com';
        }

        if (str_contains($local, '+')) {
            $local = explode('+', $local, 2)[0];
        }
        if ($local === '') {
            return null;
        }

        if ($domain === 'gmail.com') {
            $local = str_replace('.', '', $local);
        }
        if ($local === '' || $domain === '') {
            return null;
        }

        return $local . '@' . $domain;
    }
}
