<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Http;

use BlackTartan\FanVote\Mail\MagicLinkService;
use BlackTartan\FanVote\Session\SessionToken;

defined('ABSPATH') || exit;

/**
 * Uncached front-controller hop. The email link lands here, then redirects
 * to the lineup page without the token.
 */
final class MagicLinkRedirect
{
    private SessionCookie $cookie;

    public function __construct(
        private MagicLinkService $links,
        SessionToken $tokens,
    ) {
        $this->cookie = new SessionCookie($tokens);
    }

    public function hooks(): void
    {
        add_action('template_redirect', [$this, 'maybeVerify'], 0);
    }

    public function maybeVerify(): void
    {
        $raw = isset($_GET['bt_fv_token']) && is_string($_GET['bt_fv_token'])
            ? wp_unslash($_GET['bt_fv_token'])
            : '';
        if ($raw === '') {
            return;
        }

        NoCache::send();
        $result = $this->links->openLink($raw, time());
        $target = is_string($result->returnUrl) && $result->returnUrl !== ''
            ? $result->returnUrl
            : (function_exists('home_url') ? home_url('/') : '/');

        if ($result->ok && $result->voterId !== null) {
            $this->cookie->issue($result->voterId);
            $target = add_query_arg('bt_fv_verified', '1', $target);
        } else {
            $target = add_query_arg('bt_fv_link', 'invalid', $target);
        }

        wp_safe_redirect($target);
        exit;
    }
}
