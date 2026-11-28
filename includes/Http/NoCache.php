<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Http;

defined('ABSPATH') || exit;

/**
 * Stops page caches, including LiteSpeed, from storing verification and session responses.
 */
final class NoCache
{
    public static function send(): void
    {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (!defined('DONOTCACHEOBJECT')) {
            define('DONOTCACHEOBJECT', true);
        }
        if (function_exists('nocache_headers')) {
            nocache_headers();
        }
        if (function_exists('do_action')) {
            do_action('litespeed_control_set_nocache', 'bt-fan-vote');
        }
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
            header('X-LiteSpeed-Cache-Control: no-cache');
            header('CDN-Cache-Control: no-store');
        }
    }
}
