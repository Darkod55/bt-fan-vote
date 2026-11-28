<?php

/**
 * End-to-end check against a running WordPress.
 *
 *   wp eval-file bin/smoke.php
 *
 * The script registers a couple of Gmail addresses, spends the ten-vote
 * allowance across cities, refuses the next vote, and checks nominations.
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

$public = bt_smoke_request('GET', '/bt/v1/leaderboard', ['city' => 'Glasgow'], $nonce);
bt_smoke_assert($public->get_status() === 200, 'leaderboard is public');
bt_smoke_assert(count($public->get_data()['artists'] ?? []) === 6, 'public board lists the seeded artists');

$started = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => $dotted,
    'consent' => true,
], $nonce);
bt_smoke_assert($started->get_status() === 200, 'dotted Gmail address can start a session');
$startData = $started->get_data();
bt_smoke_assert(($startData['votes_remaining'] ?? null) === 10, 'new voter has 10 votes');
bt_smoke_assert(($startData['verified'] ?? null) === false, 'verified_at starts empty');
bt_smoke_assert(is_string($startData['token'] ?? null) && $startData['token'] !== '', 'session returns a signed token');
$token = (string) $startData['token'];

$again = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => $alias,
    'consent' => false,
], $nonce);
bt_smoke_assert($again->get_status() === 200, 'googlemail alias finds the same voter');
bt_smoke_assert(($again->get_data()['created'] ?? null) === false, 'alias does not create a second voter');
bt_smoke_assert(($again->get_data()['votes_remaining'] ?? null) === 10, 'alias sees the same balance');

$voterRows = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM `{$voters}` WHERE email_normalized = %s",
    'smokefan' . $uniq . '@gmail.com'
));
bt_smoke_assert($voterRows === 1, 'dotted Gmail and googlemail share one row');

$cities = ['Glasgow', 'Glasgow', 'Glasgow', 'Glasgow', 'Edinburgh', 'Edinburgh', 'Edinburgh', 'Aberdeen', 'Aberdeen', 'Aberdeen'];
$artistId = (int) $wpdb->get_var("SELECT id FROM `{$artists}` WHERE name_key = 'biffy clyro'");
bt_smoke_assert($artistId > 0, 'Biffy Clyro was seeded');

foreach ($cities as $index => $city) {
    $vote = bt_smoke_request('POST', '/bt/v1/vote', [
        'artist_id' => $artistId,
        'city' => $city,
    ], $nonce, $token);
    bt_smoke_assert($vote->get_status() === 200, 'vote ' . ($index + 1) . ' in ' . $city . ' is accepted');
    bt_smoke_assert((int) ($vote->get_data()['votes_remaining'] ?? -1) === 9 - $index, 'remaining after vote ' . ($index + 1));
}

$blocked = bt_smoke_request('POST', '/bt/v1/vote', [
    'artist_id' => $artistId,
    'city' => 'Dundee',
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
    'city' => 'Perth',
], $nonce, $token);
bt_smoke_assert($tooMany->get_status() === 409, 'a nomination also stops at ten votes');
bt_smoke_assert(
    (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$artists}` WHERE name_key = 'should not appear'") === 0,
    'refused nomination does not create an artist'
);

$returned = bt_smoke_request('GET', '/bt/v1/session', [], $nonce, $token);
bt_smoke_assert($returned->get_status() === 200, 'returning token loads the session');
bt_smoke_assert((int) ($returned->get_data()['votes_remaining'] ?? -1) === 0, 'returning voter sees zero votes left');

$fresh = bt_smoke_request('POST', '/bt/v1/session', [
    'email' => $nominator,
    'consent' => true,
], $nonce);
bt_smoke_assert($fresh->get_status() === 200, 'second voter can start a session');
$freshToken = (string) ($fresh->get_data()['token'] ?? '');

$created = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => '  The Ninth Wave  ',
    'city' => 'Perth',
], $nonce, $freshToken);
bt_smoke_assert($created->get_status() === 200, 'nomination is accepted');
bt_smoke_assert(($created->get_data()['created'] ?? null) === true, 'new artist is created');
bt_smoke_assert((int) ($created->get_data()['votes_remaining'] ?? -1) === 9, 'nomination spends one vote');

$perth = bt_smoke_request('GET', '/bt/v1/leaderboard', ['city' => 'Perth'], $nonce);
$aberdeen = bt_smoke_request('GET', '/bt/v1/leaderboard', ['city' => 'Aberdeen'], $nonce);
$perthVotes = null;
$aberdeenVotes = null;
foreach ($perth->get_data()['artists'] as $row) {
    if (($row['name'] ?? '') === 'The Ninth Wave') {
        $perthVotes = (int) $row['votes'];
    }
}
foreach ($aberdeen->get_data()['artists'] as $row) {
    if (($row['name'] ?? '') === 'The Ninth Wave') {
        $aberdeenVotes = (int) $row['votes'];
    }
}
bt_smoke_assert($perthVotes === 1, 'nominee has one vote in the nominating city');
bt_smoke_assert($aberdeenVotes === 0, 'nominee is listed in every other city with zero');

$existing = bt_smoke_request('POST', '/bt/v1/nominate', [
    'name' => 'biffy CLYRO',
    'city' => 'Inverness',
], $nonce, $freshToken);
bt_smoke_assert($existing->get_status() === 200, 'existing name can be nominated');
bt_smoke_assert(($existing->get_data()['created'] ?? null) === false, 'existing name does not duplicate the artist');
bt_smoke_assert((int) ($existing->get_data()['artist_id'] ?? 0) === $artistId, 'existing name votes for the seeded artist');

$ninthId = (int) ($created->get_data()['artist_id'] ?? 0);
$wpdb->update($artists, ['status' => 'hidden'], ['id' => $ninthId], ['%s'], ['%d']);
(new BlackTartan\FanVote\Database\TransientLeaderboardCache())->invalidate(null);
$afterHide = bt_smoke_request('GET', '/bt/v1/leaderboard', ['city' => 'Perth'], $nonce);
$visible = array_column($afterHide->get_data()['artists'], 'name');
bt_smoke_assert(!in_array('The Ninth Wave', $visible, true), 'hidden nominee leaves the public board');

$wpdb->update($artists, ['status' => 'published'], ['id' => $ninthId], ['%s'], ['%d']);
(new BlackTartan\FanVote\Database\TransientLeaderboardCache())->invalidate(null);

echo "Smoke test passed.\n";
