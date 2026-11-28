<?php

/**
 * End-to-end check against a running WordPress.
 *
 *   wp eval-file bin/smoke.php
 *
 * The script registers a couple of Gmail addresses, spends the ten-vote
 * allowance, refuses the next vote, and checks nominations.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "Run this with: wp eval-file bin/smoke.php\n");
    exit(1);
}

/**
 * @param array<string,mixed> $params
 */
function bt_smoke_request(string $method, string $route, array $params, string $nonce, ?string $token = null): WP_REST_Response
{
    $request = new WP_REST_Request($method, $route);
    if ($method !== 'GET') {
        $request->set_header('X-WP-Nonce', $nonce);
        $request->set_body_params($params);
    } else {
        $request->set_query_params($params);
    }
    if ($token !== null && $token !== '') {
        $request->set_header('X-BT-Fan-Vote-Token', $token);
    }

    $response = rest_do_request($request);
    if (!$response instanceof WP_REST_Response) {
        fwrite(STDERR, "REST dispatch failed for {$method} {$route}\n");
        exit(1);
    }

    return $response;
}

function bt_smoke_request_link(string $email, bool $consent, string $nonce): string
{
    $GLOBALS['bt_smoke_link'] = null;
    $started = bt_smoke_request('POST', '/bt/v1/session', [
        'email' => $email,
        'consent' => $consent,
        'return_url' => 'http://localhost/lineup/?bt_fv_token=stale',
    ], $nonce);
    bt_smoke_assert($started->get_status() === 200, 'check-inbox response for ' . $email);
    bt_smoke_assert(($started->get_data()['status'] ?? '') === 'check_inbox', 'status is check_inbox for ' . $email);
    bt_smoke_assert(($started->get_data()['sent'] ?? null) === true, 'magic link was sent for ' . $email);
    $link = $GLOBALS['bt_smoke_link'] ?? null;
    bt_smoke_assert(is_string($link) && str_contains((string) $link, 'bt_fv_token='), 'magic link URL captured');
    $query = wp_parse_url((string) $link, PHP_URL_QUERY);
    parse_str((string) $query, $args);

    return rawurldecode((string) ($args['bt_fv_token'] ?? ''));
}

function bt_smoke_verify(string $raw, string $nonce): string
{
    $verify = bt_smoke_request('POST', '/bt/v1/verify', ['token' => $raw], $nonce);
    bt_smoke_assert($verify->get_status() === 200, 'magic link verifies');
    bt_smoke_assert(($verify->get_data()['verified'] ?? null) === true, 'voter is verified');
    $token = (string) ($verify->get_data()['token'] ?? '');
    bt_smoke_assert($token !== '', 'verified session token');
    $again = bt_smoke_request('POST', '/bt/v1/verify', ['token' => $raw], $nonce);
    bt_smoke_assert($again->get_status() === 400, 'magic link is single-use');

    return $token;
}

function bt_smoke_assert(bool $condition, string $message): void
{
    if ($condition) {
        echo "ok  {$message}\n";
        return;
    }

    fwrite(STDERR, "FAIL {$message}\n");
    exit(1);
}

$nonce = wp_create_nonce('wp_rest');
$uniq = strtolower(wp_generate_password(8, false, false));
$dotted = 'smoke.fan.' . $uniq . '@gmail.com';
$alias = 'smokefan' . $uniq . '+tour@googlemail.com';
$nominator = 'nominator.' . $uniq . '@gmail.com';

$invalid = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => 'not-an-email',
    'consent' => true,
], $nonce);
bt_smoke_assert($invalid->get_status() === 400, 'invalid email is rejected');
bt_smoke_assert(($invalid->get_data()['code'] ?? '') === 'bt_invalid_email', 'invalid email error code');

$disposable = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => 'fan@mailinator.com',
    'consent' => true,
], $nonce);
bt_smoke_assert($disposable->get_status() === 400, 'disposable email is rejected');
bt_smoke_assert(($disposable->get_data()['code'] ?? '') === 'bt_disposable_email', 'disposable email error code');

$noConsent = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => 'noconsent.' . $uniq . '@gmail.com',
    'consent' => false,
], $nonce);
bt_smoke_assert($noConsent->get_status() === 400, 'missing consent is rejected');

global $wpdb;
$voters = $wpdb->prefix . 'bt_fan_voters';
$votes = $wpdb->prefix . 'bt_fan_votes';
$artists = $wpdb->prefix . 'bt_fan_artists';

$engine = $wpdb->get_var($wpdb->prepare(
    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
    $voters
));
bt_smoke_assert(is_string($engine) && strcasecmp($engine, 'InnoDB') === 0, 'voters table is InnoDB');

$seedCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$artists}` WHERE source = 'seed'");
bt_smoke_assert($seedCount === 6, 'six demo artists are seeded');

$cityColumn = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$votes}` LIKE %s", 'city'));
bt_smoke_assert($cityColumn === null, 'votes are not stored against a city');

$public = bt_smoke_request('GET', '/bt/v1/leaderboard', [], $nonce);
bt_smoke_assert($public->get_status() === 200, 'leaderboard is public');
$publicNames = array_column($public->get_data()['artists'] ?? [], 'name');
foreach (['Biffy Clyro', 'Lewis Capaldi', 'Paolo Nutini', 'Calvin Harris', 'The Snuts', 'Amy Macdonald'] as $seedName) {
    bt_smoke_assert(in_array($seedName, $publicNames, true), $seedName . ' is on the board');
}

add_action('bt_fan_vote_magic_link_created', static function (string $url): void {
    $GLOBALS['bt_smoke_link'] = $url;
});
add_filter('pre_wp_mail', static fn (): bool => true);

$early = bt_smoke_request('POST', '/bt/v1/vote', [
    'artist_id' => 1,
], $nonce);
bt_smoke_assert($early->get_status() === 401, 'voting before a verified session is refused');

$raw = bt_smoke_request_link($dotted, true, $nonce);
$token = bt_smoke_verify($raw, $nonce);
$session = bt_smoke_request('GET', '/bt/v1/session', [], $nonce, $token);
bt_smoke_assert($session->get_status() === 200, 'verified session loads');
bt_smoke_assert((int) ($session->get_data()['votes_remaining'] ?? -1) === 10, 'new voter has 10 votes');

$again = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => $alias,
    'consent' => true,
    'return_url' => 'http://localhost/lineup/',
], $nonce);
$GLOBALS['bt_smoke_link'] = null;
bt_smoke_assert($again->get_status() === 200, 'googlemail alias is accepted');
bt_smoke_assert(($again->get_data()['verified'] ?? null) === true, 'verified alias opens a session without a new link');
bt_smoke_assert((int) ($again->get_data()['votes_remaining'] ?? -1) === 10, 'alias sees the remaining votes');
bt_smoke_assert(($GLOBALS['bt_smoke_link'] ?? null) === null, 'verified alias does not send another link');
$token = (string) ($again->get_data()['token'] ?? $token);

$voterRows = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM `{$voters}` WHERE email_normalized = %s",
    'smokefan' . $uniq . '@gmail.com'
));
bt_smoke_assert($voterRows === 1, 'dotted Gmail and googlemail share one row');

$artistId = (int) $wpdb->get_var("SELECT id FROM `{$artists}` WHERE name_key = 'biffy clyro'");
bt_smoke_assert($artistId > 0, 'Biffy Clyro was seeded');

for ($index = 0; $index < 10; $index++) {
    $vote = bt_smoke_request('POST', '/bt/v1/vote', [
        'artist_id' => $artistId,
    ], $nonce, $token);
    bt_smoke_assert($vote->get_status() === 200, 'vote ' . ($index + 1) . ' is accepted');
    bt_smoke_assert((int) ($vote->get_data()['votes_remaining'] ?? -1) === 9 - $index, 'remaining after vote ' . ($index + 1));
}

$blocked = bt_smoke_request('POST', '/bt/v1/vote', [
    'artist_id' => $artistId,
], $nonce, $token);
bt_smoke_assert($blocked->get_status() === 409, 'eleventh vote is refused');
bt_smoke_assert(($blocked->get_data()['code'] ?? '') === 'bt_exhausted', 'eleventh vote reports exhausted');

$used = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT votes_used FROM `{$voters}` WHERE email_normalized = %s",
    'smokefan' . $uniq . '@gmail.com'
));
$cast = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM `{$votes}` WHERE voter_id = (SELECT id FROM `{$voters}` WHERE email_normalized = %s)",
    'smokefan' . $uniq . '@gmail.com'
));
bt_smoke_assert($used === 10 && $cast === 10, 'votes_used matches the audit rows at the cap');

$tooMany = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => 'Should Not Appear',
], $nonce, $token);
bt_smoke_assert($tooMany->get_status() === 200, 'a fan with no votes left can still nominate');
bt_smoke_assert(($tooMany->get_data()['review'] ?? null) === true, 'that nomination waits for review');
bt_smoke_assert((int) ($tooMany->get_data()['votes_remaining'] ?? -1) === 0, 'nominating does not give back or spend a vote');
$castAfter = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM `{$votes}` WHERE voter_id = (SELECT id FROM `{$voters}` WHERE email_normalized = %s)",
    'smokefan' . $uniq . '@gmail.com'
));
bt_smoke_assert($castAfter === 10, 'nominating does not add an eleventh ballot');

$returned = bt_smoke_request('GET', '/bt/v1/session', [], $nonce, $token);
bt_smoke_assert($returned->get_status() === 200, 'returning token loads the session');
bt_smoke_assert((int) ($returned->get_data()['votes_remaining'] ?? -1) === 0, 'returning voter sees zero votes left');
$mine = $returned->get_data()['your_votes'] ?? [];
bt_smoke_assert(
    is_array($mine) && count($mine) === 1 && ($mine[0]['name'] ?? '') === 'Biffy Clyro' && (int) ($mine[0]['votes'] ?? 0) === 10,
    'session lists only this voter\'s votes'
);

$freshRaw = bt_smoke_request_link($nominator, true, $nonce);
$freshToken = bt_smoke_verify($freshRaw, $nonce);

$nominee = 'Wave ' . $uniq;
$page = home_url('/?page_id=4');
$created = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => '  ' . $nominee . '  ',
    'return_url' => $page,
], $nonce, $freshToken);
bt_smoke_assert($created->get_status() === 200, 'nomination is accepted');
bt_smoke_assert(($created->get_data()['created'] ?? null) === true, 'new artist is created');
bt_smoke_assert(($created->get_data()['review'] ?? null) === true, 'new artist waits for review');
bt_smoke_assert((int) ($created->get_data()['votes_remaining'] ?? -1) === 10, 'nominating a new name does not spend a vote');

$board = bt_smoke_request('GET', '/bt/v1/leaderboard', [], $nonce);
$visibleBefore = array_column($board->get_data()['artists'], 'name');
bt_smoke_assert(!in_array($nominee, $visibleBefore, true), 'a nomination stays off the board until it is approved');

$publicSuggest = bt_smoke_request('GET', '/bt/v1/suggest', ['q' => 'paulo nutini'], $nonce);
$publicNames = array_column($publicSuggest->get_data()['suggestions'] ?? [], 'name');
bt_smoke_assert(in_array('Paolo Nutini', $publicNames, true), 'a close public spelling suggests Paolo Nutini');
$privateSuggest = bt_smoke_request('GET', '/bt/v1/suggest', ['q' => $nominee], $nonce);
$privateNames = array_column($privateSuggest->get_data()['suggestions'] ?? [], 'name');
bt_smoke_assert(!in_array($nominee, $privateNames, true), 'names waiting for review are not suggested publicly');

$waiting = bt_smoke_request('GET', '/bt/v1/session', [], $nonce, $freshToken);
$waitingRow = null;
$ninthId = (int) ($created->get_data()['artist_id'] ?? 0);
foreach ($waiting->get_data()['your_votes'] ?? [] as $row) {
    if ((int) ($row['artist_id'] ?? 0) === $ninthId) {
        $waitingRow = $row;
    }
}
bt_smoke_assert(
    is_array($waitingRow) && ($waitingRow['review'] ?? false) === true && ($waitingRow['name'] ?? '') === $nominee && (int) ($waitingRow['votes'] ?? -1) === 0,
    'the nominator can see their own name while it is in review, without a vote'
);

$storedPage = (string) $wpdb->get_var($wpdb->prepare("SELECT page_url FROM `{$artists}` WHERE id = %d", $ninthId));
$expectedPage = BlackTartan\FanVote\Mail\ReturnUrl::clean($page, home_url('/'));
bt_smoke_assert($storedPage === $expectedPage, 'the nomination remembers the page it was submitted from');
$GLOBALS['bt_smoke_mail'] = null;
add_filter('pre_wp_mail', static function ($shortCircuit, array $atts) {
    $GLOBALS['bt_smoke_mail'] = $atts;

    return true;
}, 10, 2);
$mailed = (new BlackTartan\FanVote\Mail\ApprovalMailer())->notify($ninthId);
remove_all_filters('pre_wp_mail');
bt_smoke_assert($mailed === true, 'approval email is handed to wp_mail');
$mail = is_array($GLOBALS['bt_smoke_mail']) ? $GLOBALS['bt_smoke_mail'] : [];
bt_smoke_assert(($mail['to'] ?? '') === $nominator, 'approval email goes to the nominator');
bt_smoke_assert(str_contains((string) ($mail['message'] ?? ''), $expectedPage), 'approval email links back to the page');

$wpdb->update($artists, ['status' => 'published'], ['id' => $ninthId], ['%s'], ['%d']);
BlackTartan\FanVote\Voting\ApprovedSeed::grant($wpdb, $artists, $ninthId);
(new BlackTartan\FanVote\Database\TransientLeaderboardCache())->invalidate();
$board = bt_smoke_request('GET', '/bt/v1/leaderboard', [], $nonce);
$nomineeVotes = null;
foreach ($board->get_data()['artists'] as $row) {
    if (($row['name'] ?? '') === $nominee) {
        $nomineeVotes = (int) $row['votes'];
    }
}
bt_smoke_assert($nomineeVotes === 5, 'an approved nominee opens with five votes');

$existing = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => 'biffy CLYRO',
], $nonce, $freshToken);
bt_smoke_assert($existing->get_status() === 200, 'existing name can be nominated');
bt_smoke_assert(($existing->get_data()['created'] ?? null) === false, 'existing name does not duplicate the artist');
bt_smoke_assert((int) ($existing->get_data()['artist_id'] ?? 0) === $artistId, 'existing name votes for the seeded artist');

$typo = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => 'Biffy Clyroo',
    'return_url' => $page,
], $nonce, $freshToken);
bt_smoke_assert($typo->get_status() === 200, 'a close spelling does not create an artist');
bt_smoke_assert(($typo->get_data()['suggestions'][0]['name'] ?? '') === 'Biffy Clyro', 'close spelling suggests Biffy Clyro');
bt_smoke_assert(
    (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$artists}` WHERE name_key = 'biffy clyroo'") === 0,
    'a suggestion does not store the misspelling'
);
$snutsId = (int) $wpdb->get_var("SELECT id FROM `{$artists}` WHERE name = 'The Snuts'");
$snuts = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => 'Snuts',
], $nonce, $freshToken);
bt_smoke_assert(($snuts->get_data()['created'] ?? null) === false, 'Snuts does not create a second artist');
bt_smoke_assert((int) ($snuts->get_data()['artist_id'] ?? 0) === $snutsId, 'Snuts votes for The Snuts');

$wpdb->update($artists, ['status' => 'hidden'], ['id' => $ninthId], ['%s'], ['%d']);
(new BlackTartan\FanVote\Database\TransientLeaderboardCache())->invalidate();
$afterHide = bt_smoke_request('GET', '/bt/v1/leaderboard', [], $nonce);
$visible = array_column($afterHide->get_data()['artists'], 'name');
bt_smoke_assert(!in_array($nominee, $visible, true), 'hidden nominee leaves the public board');
$hiddenHistory = bt_smoke_request('GET', '/bt/v1/session', [], $nonce, $freshToken);
$hiddenRow = null;
foreach ($hiddenHistory->get_data()['your_votes'] ?? [] as $row) {
    if ((int) ($row['artist_id'] ?? 0) === $ninthId) {
        $hiddenRow = $row;
    }
}
bt_smoke_assert(is_array($hiddenRow) && ($hiddenRow['hidden'] ?? false) === true && ($hiddenRow['name'] ?? 'x') === '', 'hidden artist name is omitted from your votes');
bt_smoke_assert(($hiddenRow['nominated'] ?? false) === true, 'nomination is marked on your votes');

$wpdb->update($artists, ['status' => 'published'], ['id' => $ninthId], ['%s'], ['%d']);
(new BlackTartan\FanVote\Database\TransientLeaderboardCache())->invalidate();

echo "Smoke test passed.\n";
