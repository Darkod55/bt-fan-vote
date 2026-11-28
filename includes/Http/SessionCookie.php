<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Http;

use BlackTartan\FanVote\Session\SessionToken;

defined('ABSPATH') || exit;

/**
 * HttpOnly session cookie. The same token is returned in JSON for non-browser clients.
 */
final class SessionCookie
{
    public const NAME = 'bt_fan_vote_session';

    public function __construct(
        private SessionToken $tokens,
        private int $ttlSeconds = 2592000,
    ) {
    }

    public function issue(int $voterId): string
    {
        $expires = time() + $this->ttlSeconds;
        $token = $this->tokens->issue($voterId, $expires);
        $this->send($token, $expires);

        return $token;
    }

    public function clear(): void
    {
        $this->send('', time() - 3600);
    }

    public function tokenFromRequest(\WP_REST_Request $request): string
    {
        $header = $request->get_header('x-bt-fan-vote-token');
        if (is_string($header) && $header !== '') {
            return $header;
        }

        $cookie = $_COOKIE[self::NAME] ?? '';

        return is_string($cookie) ? $cookie : '';
    }

    private function send(string $value, int $expires): void
    {
        $options = [
            'expires' => $expires,
            'path' => '/',
            'secure' => function_exists('is_ssl') && is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        if (defined('COOKIE_DOMAIN') && is_string(COOKIE_DOMAIN) && COOKIE_DOMAIN !== '') {
            $options['domain'] = COOKIE_DOMAIN;
        }
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::NAME, $value, $options);
        }

        if ($value === '') {
            unset($_COOKIE[self::NAME]);
            return;
        }

        $_COOKIE[self::NAME] = $value;
    }
}
