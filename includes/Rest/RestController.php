<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Rest;

use BlackTartan\FanVote\Http\IpHasher;
use BlackTartan\FanVote\Http\SessionCookie;
use BlackTartan\FanVote\Session\SessionService;
use BlackTartan\FanVote\Session\SessionToken;
use BlackTartan\FanVote\Voting\ArtistStore;
use BlackTartan\FanVote\Voting\CachedLeaderboard;
use BlackTartan\FanVote\Voting\VoteService;
use BlackTartan\FanVote\Voting\Voter;
use BlackTartan\FanVote\Voting\VoterStore;
use BlackTartan\FanVote\Cities;

defined('ABSPATH') || exit;

/**
 * Public bt/v1 routes. They do not require a WordPress account.
 * State-changing routes require a REST nonce so a third-party page cannot
 * spend the HttpOnly cookie. A signed token identifies the voter.
 */
final class RestController
{
    private SessionCookie $cookie;

    private IpHasher $ips;

    public function __construct(
        private SessionService $sessions,
        private VoteService $votes,
        private VoterStore $voters,
        private ArtistStore $artists,
        private CachedLeaderboard $leaderboard,
        private SessionToken $tokens,
        private int $limit,
    ) {
        $this->cookie = new SessionCookie($tokens);
        $this->ips = new IpHasher();
    }

    public function hooks(): void
    {
        add_action('rest_api_init', [$this, 'register']);
    }

    public function register(): void
    {
        register_rest_route('bt/v1', '/session', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'currentSession'],
                'permission_callback' => '__return_true',
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'startSession'],
                'permission_callback' => [$this, 'canWrite'],
            ],
        ]);

        register_rest_route('bt/v1', '/session/logout', [
            'methods' => 'POST',
            'callback' => [$this, 'logout'],
            'permission_callback' => [$this, 'canWrite'],
        ]);

        register_rest_route('bt/v1', '/vote', [
            'methods' => 'POST',
            'callback' => [$this, 'vote'],
            'permission_callback' => [$this, 'canWrite'],
        ]);

        register_rest_route('bt/v1', '/nominate', [
            'methods' => 'POST',
            'callback' => [$this, 'nominate'],
            'permission_callback' => [$this, 'canWrite'],
        ]);

        register_rest_route('bt/v1', '/leaderboard', [
            'methods' => 'GET',
            'callback' => [$this, 'leaderboard'],
            'permission_callback' => '__return_true',
            'args' => [
                'city' => [
                    'required' => true,
                    'type' => 'string',
                ],
            ],
        ]);
    }

    /**
     * @return true|\WP_Error
     */
    public function canWrite(\WP_REST_Request $request): bool|\WP_Error
    {
        $nonce = $request->get_header('X-WP-Nonce');
        if (is_string($nonce) && $nonce !== '' && wp_verify_nonce($nonce, 'wp_rest')) {
            return true;
        }

        return new \WP_Error(
            'bt_bad_nonce',
            __('Reload the page and try again.', 'bt-fan-vote'),
            ['status' => 403]
        );
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function currentSession(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $voter = $this->voterFromRequest($request);
        if (!$voter instanceof Voter) {
            return $this->error('no_session', __('Enter your email to vote.', 'bt-fan-vote'));
        }

        return $this->sessionResponse($voter, false, null);
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function startSession(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        /**
         * TODO(phase-2): Cloudflare Turnstile.
         * Return false (or a WP_Error) from `bt_fan_vote_verify_human` after
         * siteverify fails. Phase 1 does not call Turnstile.
         */
        $human = apply_filters('bt_fan_vote_verify_human', true, $request);
        if ($human instanceof \WP_Error) {
            return $human;
        }
        if ($human !== true) {
            return $this->error('human_check', __('Confirm you are human and try again.', 'bt-fan-vote'));
        }

        $email = $this->emailParam($request);
        $consent = $this->consentParam($request);
        $result = $this->sessions->start($email, $consent, $this->ips->hash($this->ips->clientIp()));
        if (!$result->ok || !$result->voter instanceof Voter) {
            return $this->error($result->code, $result->message);
        }

        if ($result->created) {
            /**
             * TODO(phase-2): send a confirmation email.
             * verified_at is left null on purpose. Votes are stored as "counted"
             * unless `bt_fan_vote_default_vote_status` returns "pending".
             * The leaderboard ignores every other status, and expires_at can
             * drop unconfirmed rows later without deleting the audit trail.
             */
            do_action('bt_fan_vote_voter_registered', $result->voter->id, $result->voter->emailOriginal, $request);
        }

        $token = $this->cookie->issue($result->voter->id);

        return $this->sessionResponse($result->voter, $result->created, $token, $result->votesRemaining);
    }

    public function logout(): \WP_REST_Response
    {
        $this->cookie->clear();

        return new \WP_REST_Response(['ok' => true]);
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function vote(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $voter = $this->voterFromRequest($request);
        if (!$voter instanceof Voter) {
            return $this->error('no_session', __('Enter your email to vote.', 'bt-fan-vote'));
        }

        $artistId = absint($request->get_param('artist_id'));
        $city = $this->cityParam($request);
        try {
            $result = $this->votes->cast($voter->id, $artistId, $city, $this->voteStatus($voter->id));
        } catch (\Throwable $error) {
            return $this->serverError($error);
        }
        if (!$result->ok) {
            return $this->error($result->code, '', ['votes_remaining' => $result->votesRemaining]);
        }

        return $this->ballotResponse($result->artistId, $city, $result->votesRemaining, false);
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function nominate(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $voter = $this->voterFromRequest($request);
        if (!$voter instanceof Voter) {
            return $this->error('no_session', __('Enter your email to vote.', 'bt-fan-vote'));
        }

        $name = $this->textParam($request, 'name');
        $city = $this->cityParam($request);
        try {
            $result = $this->votes->nominate($voter->id, $name, $city, $this->voteStatus($voter->id));
        } catch (\Throwable $error) {
            return $this->serverError($error);
        }
        if (!$result->ok) {
            return $this->error($result->code, '', ['votes_remaining' => $result->votesRemaining]);
        }

        return $this->ballotResponse($result->artistId, $city, $result->votesRemaining, $result->createdArtist);
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function leaderboard(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $city = Cities::canonicalize($this->cityParam($request));
        if ($city === null) {
            return $this->error('bad_city', __('Choose a city from the list.', 'bt-fan-vote'));
        }

        $response = new \WP_REST_Response([
            'city' => $city,
            'artists' => $this->leaderboard->forCity($city),
        ]);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    private function voterFromRequest(\WP_REST_Request $request): ?Voter
    {
        $token = $this->cookie->tokenFromRequest($request);
        if ($token === '') {
            return null;
        }

        $claims = $this->tokens->parse($token, time());
        if ($claims === null) {
            return null;
        }

        return $this->voters->findById($claims->voterId);
    }

    private function voteStatus(int $voterId): string
    {
        $status = apply_filters('bt_fan_vote_default_vote_status', 'counted', $voterId);
        if (!is_string($status) || !in_array($status, ['counted', 'pending'], true)) {
            return 'counted';
        }

        return $status;
    }

    /**
     * @param array<string,mixed> $extra
     */
    private function error(string $code, string $fallback, array $extra = []): \WP_Error
    {
        $messages = [
            'invalid_email' => __('Enter a valid email address.', 'bt-fan-vote'),
            'junk_email' => __('That email address cannot be used to vote.', 'bt-fan-vote'),
            'disposable_email' => __('Disposable email addresses are not allowed.', 'bt-fan-vote'),
            'no_mail_host' => __('We could not verify that email domain. Use a regular inbox.', 'bt-fan-vote'),
            'rate_limited' => __('Too many new emails from this network. Try again in a little while.', 'bt-fan-vote'),
            'consent_required' => __('Please confirm we can store your email for this campaign.', 'bt-fan-vote'),
            'exhausted' => sprintf(
                /* translators: %d: number of votes allowed for the whole campaign */
                __('You have used all %d votes.', 'bt-fan-vote'),
                $this->limit
            ),
            'bad_city' => __('Choose a city from the list.', 'bt-fan-vote'),
            'bad_name' => __('Enter an artist or band name (100 characters max).', 'bt-fan-vote'),
            'unknown_artist' => __('That artist is not on the leaderboard.', 'bt-fan-vote'),
            'hidden' => __('That artist is not open for votes.', 'bt-fan-vote'),
            'bad_status' => __('That vote could not be accepted.', 'bt-fan-vote'),
            'unknown_voter' => __('Enter your email to vote.', 'bt-fan-vote'),
            'no_session' => __('Enter your email to vote.', 'bt-fan-vote'),
            'human_check' => __('Confirm you are human and try again.', 'bt-fan-vote'),
        ];

        $status = match ($code) {
            'rate_limited' => 429,
            'exhausted' => 409,
            'no_session', 'unknown_voter' => 401,
            'unknown_artist', 'hidden' => 404,
            'human_check' => 403,
            default => 400,
        };

        return new \WP_Error(
            'bt_' . $code,
            $messages[$code] ?? ($fallback !== '' ? $fallback : __('Something went wrong.', 'bt-fan-vote')),
            array_merge(['status' => $status], $extra)
        );
    }

    private function serverError(\Throwable $error): \WP_Error
    {
        if (function_exists('error_log')) {
            error_log('bt-fan-vote: ' . $error->getMessage());
        }

        return new \WP_Error(
            'bt_unavailable',
            __('That could not be saved. Try again.', 'bt-fan-vote'),
            ['status' => 500]
        );
    }

    private function sessionResponse(Voter $voter, bool $created, ?string $token, ?int $remaining = null): \WP_REST_Response
    {
        $remaining ??= max(0, $this->limit - $voter->votesUsed);
        $data = [
            'email' => $voter->emailOriginal,
            'votes_used' => $voter->votesUsed,
            'votes_remaining' => $remaining,
            'limit' => $this->limit,
            'verified' => $voter->verifiedAt !== null,
            'created' => $created,
        ];
        if ($token !== null) {
            $data['token'] = $token;
        }

        return new \WP_REST_Response($data);
    }

    private function ballotResponse(?int $artistId, string $city, int $remaining, bool $created): \WP_REST_Response
    {
        $name = '';
        if ($artistId !== null) {
            $artist = $this->artists->findById($artistId);
            $name = $artist?->name ?? '';
        }

        return new \WP_REST_Response([
            'ok' => true,
            'artist_id' => $artistId,
            'artist_name' => $name,
            'city' => Cities::canonicalize($city) ?? $city,
            'created' => $created,
            'votes_remaining' => $remaining,
            'votes_used' => max(0, $this->limit - $remaining),
            'limit' => $this->limit,
        ]);
    }

    private function consentParam(\WP_REST_Request $request): bool
    {
        $consent = $request->get_param('consent');

        return $consent === true || $consent === 1 || $consent === '1' || $consent === 'true';
    }

    private function emailParam(\WP_REST_Request $request): string
    {
        $email = $request->get_param('email');
        $email = is_string($email) ? $email : '';
        $email = wp_strip_all_tags($email);
        $email = preg_replace('/[\x00-\x1F\x7F]/', '', $email) ?? '';

        return trim($email);
    }

    private function cityParam(\WP_REST_Request $request): string
    {
        $city = $request->get_param('city');
        $city = is_string($city) ? $city : '';

        return trim(wp_strip_all_tags($city));
    }

    private function textParam(\WP_REST_Request $request, string $key): string
    {
        $value = $request->get_param($key);
        $value = is_string($value) ? $value : '';

        return trim(wp_strip_all_tags($value));
    }
}
