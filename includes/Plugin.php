<?php

declare(strict_types=1);

namespace BlackTartan\FanVote;

use BlackTartan\FanVote\Admin\AdminPage;
use BlackTartan\FanVote\Cron\DigestCron;
use BlackTartan\FanVote\Database\TransientLeaderboardCache;
use BlackTartan\FanVote\Database\WpdbArtistStore;
use BlackTartan\FanVote\Database\WpdbBallotSource;
use BlackTartan\FanVote\Database\WpdbLoginTokenStore;
use BlackTartan\FanVote\Database\WpdbUnitOfWork;
use BlackTartan\FanVote\Database\WpdbVoteStore;
use BlackTartan\FanVote\Database\WpdbVoterStore;
use BlackTartan\FanVote\Email\BuiltinSyntaxChecker;
use BlackTartan\FanVote\Email\CheckdnsrrResolver;
use BlackTartan\FanVote\Email\DisposableDomainList;
use BlackTartan\FanVote\Email\EmailNormalizer;
use BlackTartan\FanVote\Email\EmailValidator;
use BlackTartan\FanVote\Email\JunkLocalPartCheck;
use BlackTartan\FanVote\Email\TransientRateLimiter;
use BlackTartan\FanVote\Frontend\Shortcode;
use BlackTartan\FanVote\Http\MagicLinkRedirect;
use BlackTartan\FanVote\Mail\MagicLinkMailer;
use BlackTartan\FanVote\Mail\MagicLinkService;
use BlackTartan\FanVote\Mail\SendWindow;
use BlackTartan\FanVote\Mail\TransientSendLog;
use BlackTartan\FanVote\Rest\RestController;
use BlackTartan\FanVote\Session\SessionService;
use BlackTartan\FanVote\Session\SessionToken;
use BlackTartan\FanVote\Voting\CachedLeaderboard;
use BlackTartan\FanVote\Voting\Leaderboard;
use BlackTartan\FanVote\Voting\VoteService;

defined('ABSPATH') || exit;

final class Plugin
{
    public static function boot(): void
    {
        add_action('plugins_loaded', [Activator::class, 'maybeUpgrade'], 5);
        add_action('plugins_loaded', [self::class, 'register']);
    }

    public static function register(): void
    {
        load_plugin_textdomain(
            'bt-fan-vote',
            false,
            dirname(plugin_basename(BT_FAN_VOTE_FILE)) . '/languages'
        );

        $limit = self::voteLimit();
        $voters = new WpdbVoterStore();
        $artists = new WpdbArtistStore();
        $voteRows = new WpdbVoteStore();
        $cache = new TransientLeaderboardCache();
        $voting = new VoteService(
            $voters,
            $artists,
            $voteRows,
            new WpdbUnitOfWork(),
            $cache,
            $limit
        );
        $sessions = new SessionService(self::validator(), $voters, $limit);
        $tokens = new SessionToken(self::tokenKey());
        $leaderboard = new CachedLeaderboard(
            new WpdbBallotSource($artists, $voteRows, new Leaderboard()),
            $cache
        );
        $links = new MagicLinkService(
            new WpdbLoginTokenStore(),
            $voters,
            new TransientSendLog('bt_fv_mse_'),
            new TransientSendLog('bt_fv_msi_'),
            new SendWindow(60, 5),
            new SendWindow(0, 8),
            new MagicLinkMailer(),
            self::magicLinkPrefix(),
            45 * MINUTE_IN_SECONDS
        );

        (new RestController($sessions, $voting, $voters, $artists, $leaderboard, $tokens, $links, $limit))->hooks();
        (new MagicLinkRedirect($links, $tokens))->hooks();
        (new Shortcode($limit))->hooks();
        DigestCron::hooks();

        if (is_admin()) {
            (new AdminPage($cache))->hooks();
        }
    }

    public static function voteLimit(): int
    {
        $limit = 10;
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('bt_fan_vote_vote_limit', 10);
            if (is_numeric($filtered)) {
                $limit = (int) $filtered;
            }
        }

        return $limit >= 1 ? $limit : 10;
    }

    public static function tokenKey(): string
    {
        if (function_exists('wp_salt')) {
            return (string) wp_salt('auth') . '|bt-fan-vote';
        }
        if (defined('AUTH_KEY') && is_string(AUTH_KEY) && AUTH_KEY !== '') {
            return AUTH_KEY . '|bt-fan-vote';
        }

        return 'bt-fan-vote-dev-key';
    }

    private static function magicLinkPrefix(): string
    {
        $home = function_exists('home_url') ? home_url('/') : '/';
        $separator = str_contains($home, '?') ? '&' : '?';

        return $home . $separator . 'bt_fv_token=';
    }

    private static function validator(): EmailValidator
    {
        $perHour = 5;
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('bt_fan_vote_new_email_rate_limit', 5);
            if (is_numeric($filtered)) {
                $perHour = (int) $filtered;
            }
        }
        if ($perHour < 1) {
            $perHour = 5;
        }

        $junk = JunkLocalPartCheck::DEFAULTS;
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('bt_fan_vote_junk_local_parts', $junk);
            if (is_array($filtered)) {
                $junk = [];
                foreach ($filtered as $local) {
                    if (is_string($local) && $local !== '') {
                        $junk[] = $local;
                    }
                }
            }
        }

        $window = defined('HOUR_IN_SECONDS') ? (int) HOUR_IN_SECONDS : 3600;
        $validator = EmailValidator::withDefaults(
            new EmailNormalizer(),
            new BuiltinSyntaxChecker(),
            DisposableDomainList::bundled(),
            new CheckdnsrrResolver(),
            new TransientRateLimiter($perHour, $window),
            $junk
        );

        if (function_exists('apply_filters')) {
            $filtered = apply_filters('bt_fan_vote_email_validator', $validator);
            if ($filtered instanceof EmailValidator) {
                $validator = $filtered;
            }
        }

        return $validator;
    }
}
