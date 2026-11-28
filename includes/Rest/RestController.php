<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Rest;

use BlackTartan\FanVote\Artists\MatchThresholds;
use BlackTartan\FanVote\Artists\NameMatch;
use BlackTartan\FanVote\Database\VoterHistory;
use BlackTartan\FanVote\Http\IpHasher;
use BlackTartan\FanVote\Http\NoCache;
use BlackTartan\FanVote\Http\SessionCookie;
use BlackTartan\FanVote\Mail\LoginPolicy;
use BlackTartan\FanVote\Mail\MagicLinkService;
use BlackTartan\FanVote\Mail\ReturnUrl;
use BlackTartan\FanVote\Mail\SendWindow;
use BlackTartan\FanVote\Mail\TransientSendLog;
use BlackTartan\FanVote\Session\SessionService;
use BlackTartan\FanVote\Session\SessionToken;
use BlackTartan\FanVote\Voting\ArtistStore;
use BlackTartan\FanVote\Voting\CachedLeaderboard;
use BlackTartan\FanVote\Voting\VoteService;
use BlackTartan\FanVote\Voting\Voter;
use BlackTartan\FanVote\Voting\VoterStore;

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
        private MagicLinkService $links,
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

        register_rest_route('bt/v1', '/verify', [
            'methods' => 'POST',
            'callback' => [$this, 'verify'],
            'permission_callback' => [$this, 'canWrite'],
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

        register_rest_route('bt/v1', '/suggest', [
            'methods' => 'GET',
            'callback' => [$this, 'suggest'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('bt/v1', '/leaderboard', [
            'methods' => 'GET',
            'callback' => [$this, 'leaderboard'],
            'permission_callback' => '__return_true',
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
        NoCache::send();
        $voter = $this->voterFromRequest($request);
        if (!$voter instanceof Voter || $voter->verifiedAt === null) {
            return $this->error('no_session', __('Enter your email to vote.', 'bt-fan-vote'));
        }

        $response = $this->sessionResponse($voter, false, null);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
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
        if (!$consent) {
            return $this->error('consent_required', __('Please confirm we can store your email for this campaign.', 'bt-fan-vote'));
        }

        $ipHash = $this->ips->hash($this->ips->clientIp());
        $limited = $this->sessionAttemptLimited($ipHash);
        if ($limited instanceof \WP_Error) {
            return $limited;
        }

        $result = $this->sessions->start($email, $consent, $ipHash);
        if (!$result->ok || !$result->voter instanceof Voter) {
            return $this->error($result->code, $result->message);
        }

        if ($result->created) {
            do_action('bt_fan_vote_voter_registered', $result->voter->id, $result->voter->emailOriginal, $request);
        }

        $requireEveryDevice = apply_filters('bt_fan_vote_require_link_every_device', false) === true;
        if (!(new LoginPolicy())->needsMagicLink($result->voter->verifiedAt, $requireEveryDevice)) {
            NoCache::send();
            $token = $this->cookie->issue($result->voter->id);
            $response = $this->sessionResponse($result->voter, false, $token);
            $response->header('Cache-Control', 'no-store, private');

            return $response;
        }

        $returnUrl = ReturnUrl::clean((string) $request->get_param('return_url'), home_url('/'));
        $sent = $this->links->requestLink(
            $result->voter->id,
            $email,
            $returnUrl,
            $ipHash,
            time(),
            $result->voter->emailNormalized
        );
        NoCache::send();
        $response = new \WP_REST_Response([
            'status' => 'check_inbox',
            'sent' => $sent['sent'],
            'retry_after' => $sent['retry_after'],
        ]);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function verify(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        NoCache::send();
        $raw = $request->get_param('token');
        $raw = is_string($raw) ? $raw : '';
        $opened = $this->links->openLink($raw, time());
        if (!$opened->ok || $opened->voterId === null) {
            return $this->error(
                'invalid_link',
                __('This link is no longer valid. Enter your email and we will send a new one.', 'bt-fan-vote')
            );
        }

        $voter = $this->voters->findById($opened->voterId);
        if (!$voter instanceof Voter || $voter->verifiedAt === null) {
            return $this->error(
                'invalid_link',
                __('This link is no longer valid. Enter your email and we will send a new one.', 'bt-fan-vote')
            );
        }

        $token = $this->cookie->issue($voter->id);
        $response = $this->sessionResponse($voter, false, $token);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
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
        $voter = $this->requireVerified($request);
        if ($voter instanceof \WP_Error) {
            return $voter;
        }

        $artistId = absint($request->get_param('artist_id'));
        try {
            $result = $this->votes->cast($voter->id, $artistId, $this->voteStatus($voter->id));
        } catch (\Throwable $error) {
            return $this->serverError($error);
        }
        if (!$result->ok) {
            return $this->error($result->code, '', ['votes_remaining' => $result->votesRemaining]);
        }

        return $this->ballotResponse($result->artistId, $result->votesRemaining, false);
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function nominate(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $voter = $this->requireVerified($request);
        if ($voter instanceof \WP_Error) {
            return $voter;
        }

        $name = $this->textParam($request, 'name');
        $pageUrl = ReturnUrl::clean($this->textParam($request, 'return_url'), home_url('/'));
        $confirm = $request->get_param('confirm');
        $confirmed = $confirm === true || $confirm === 1 || $confirm === '1' || $confirm === 'true';
        try {
            $result = $this->votes->nominate(
                $voter->id,
                $name,
                $this->voteStatus($voter->id),
                $pageUrl,
                $confirmed,
                MatchThresholds::fromFilters()
            );
        } catch (\Throwable $error) {
            return $this->serverError($error);
        }
        if ($result->code === 'suggest') {
            return new \WP_REST_Response([
                'ok' => true,
                'suggestions' => array_map(static fn (array $hit): array => [
                    'id' => $hit['id'],
                    'name' => $hit['name'],
                    'status' => $hit['status'],
                ], $result->suggestions),
                'created' => false,
                'review' => false,
                'votes_remaining' => $result->votesRemaining,
            ]);
        }
        if (!$result->ok) {
            return $this->error($result->code, '', ['votes_remaining' => $result->votesRemaining]);
        }

        return $this->ballotResponse($result->artistId, $result->votesRemaining, $result->createdArtist);
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function suggest(\WP_REST_Request $request): \WP_REST_Response
    {
        NoCache::send();
        $query = $this->textParam($request, 'q');
        $hits = [];
        if (mb_strlen($query) >= 2) {
            $hits = (new NameMatch(MatchThresholds::fromFilters()))->suggest(
                $query,
                $this->artists->candidates(),
                true
            );
        }

        $response = new \WP_REST_Response([
            'suggestions' => array_map(static fn (array $hit): array => [
                'id' => $hit['id'],
                'name' => $hit['name'],
            ], $hits),
        ]);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
    }

    public function leaderboard(): \WP_REST_Response
    {
        NoCache::send();
        $response = new \WP_REST_Response([
            'artists' => $this->leaderboard->get(),
        ]);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * @return Voter|\WP_Error
     */
    private function requireVerified(\WP_REST_Request $request): Voter|\WP_Error
    {
        NoCache::send();
        $voter = $this->voterFromRequest($request);
        if (!$voter instanceof Voter) {
            return $this->error('no_session', __('Enter your email to vote.', 'bt-fan-vote'));
        }
        if ($voter->verifiedAt === null) {
            return $this->error(
                'unverified',
                __('Confirm your email before you vote. Check your inbox for the link.', 'bt-fan-vote')
            );
        }

        return $voter;
    }

    private function sessionAttemptLimited(string $ipHash): ?\WP_Error
    {
        $log = new TransientSendLog('bt_fv_ses_');
        $now = time();
        $decision = (new SendWindow(0, 30))->evaluate($log->timestamps($ipHash), $now);
        if (!$decision['allowed']) {
            return $this->error(
                'rate_limited',
                __('Too many sign-in attempts from this network. Try again in a little while.', 'bt-fan-vote'),
                ['retry_after' => $decision['retry_after']]
            );
        }
        $log->record($ipHash, $now);

        return null;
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
            'bad_name' => __('Enter an artist or band name (100 characters max).', 'bt-fan-vote'),
            'unknown_artist' => __('That artist is not on the leaderboard.', 'bt-fan-vote'),
            'hidden' => __('That artist is not open for votes.', 'bt-fan-vote'),
            'bad_status' => __('That vote could not be accepted.', 'bt-fan-vote'),
            'unknown_voter' => __('Enter your email to vote.', 'bt-fan-vote'),
            'no_session' => __('Enter your email to vote.', 'bt-fan-vote'),
            'unverified' => __('Confirm your email before you vote. Check your inbox for the link.', 'bt-fan-vote'),
            'invalid_link' => __('This link is no longer valid. Enter your email and we will send a new one.', 'bt-fan-vote'),
            'human_check' => __('Confirm you are human and try again.', 'bt-fan-vote'),
        ];

        $status = match ($code) {
            'rate_limited' => 429,
            'exhausted' => 409,
            'no_session', 'unknown_voter' => 401,
            'unverified' => 403,
            'invalid_link' => 400,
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
            'your_votes' => (new VoterHistory())->forVoter($voter->id),
        ];
        if ($token !== null) {
            $data['token'] = $token;
        }

        return new \WP_REST_Response($data);
    }

    private function ballotResponse(?int $artistId, int $remaining, bool $created): \WP_REST_Response
    {
        $name = '';
        $review = false;
        if ($artistId !== null) {
            $artist = $this->artists->findById($artistId);
            $name = $artist?->name ?? '';
            $review = $artist?->status === 'review';
        }

        return new \WP_REST_Response([
            'ok' => true,
            'artist_id' => $artistId,
            'artist_name' => $name,
            'created' => $created,
            'review' => $review,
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

    private function textParam(\WP_REST_Request $request, string $key): string
    {
        $value = $request->get_param($key);
        $value = is_string($value) ? $value : '';

        return trim(wp_strip_all_tags($value));
    }
}
