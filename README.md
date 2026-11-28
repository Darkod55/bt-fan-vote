# Black Tartan Fan Vote

Phase 1 of **You Pick The Lineup** for the Black Tartan site. Fans see one leaderboard and spend a shared pool of **10 votes** on artists. Nominating someone new costs one vote and adds them to that board.

The leaderboard is public. Voting and nominating require an email. The ten-vote cap is enforced in MySQL with a conditional `UPDATE`, not in the browser.

This build is a shortcode plus a REST API so it can be tried on a local WordPress. The campaign UI is meant to move later to a BlockStudio block (Alpine and Tailwind in the Sage theme) that calls the same `bt/v1` endpoints.

## Requirements

- WordPress 6.2 or newer
- PHP 8.1 or newer
- MySQL or MariaDB with InnoDB (the vote cap depends on row-level transactions)

## Install

1. Copy this directory to `wp-content/plugins/bt-fan-vote`. The main file is `bt-fan-vote.php` in that folder.
2. Activate **Black Tartan Fan Vote**. Activation creates three tables and seeds the six demo artists at zero votes.
3. Put `[bt_fan_vote]` on a page.

The demo's starting numbers were browser-only sample data. They are not imported. A new campaign starts at zero so every vote on the board is a real one.

The shortcode does not paint a page background. Drop it into the dark Elementor template: copy is white, cards and the gold buttons stay readable on that background. On a wide screen the columns are about 40:60. The title, intro, and email box sit in a sticky left column. The leaderboard and the nomination box sit on the right. Below 782px those stack into one column, title and email first, and the left column is not sticky.

### Typography and colour

Inside `.bt-fan-vote` the family is Poppins, not the site global (so it does not pick up DIN Arabic). It is exposed as `--bt-fv-font`, which defaults to `"Poppins", sans-serif`. The title is an `h1` at weight 700. Section headings are `h2`, artist names are `h4` at weight 700, and copy, labels, and buttons are `p`, `label`, and `button`. The card shows the rank and the vote count only; genre stays in the database and the admin screen. Size, line-height, and letter-spacing still follow Elementor when the kit defines them, via `:where()` so the kit wins:

| Element | Elementor variables |
| --- | --- |
| `h1` (size and spacing; weight stays 700) | `--e-global-typography-primary-*` |
| `h2` | `--e-global-typography-secondary-*` |
| `h4`, `p`, fields | `--e-global-typography-text-*` |
| `label`, `button` | `--e-global-typography-accent-*` |

Rank and genre use a small `em` size so they scale with the inherited size.

The plugin does not load Poppins from Google Fonts. If the site already serves that family, `font-family: Poppins` uses it. If it does not, opt in with the `bt_fan_vote_enqueue_poppins` filter. That enqueues weights 400 and 700 only when no style handle or URL already mentions Poppins:

```php
add_filter('bt_fan_vote_enqueue_poppins', '__return_true');
```

Colours and the family are the override point. In Additional CSS or the Elementor page:

```css
.bt-fan-vote {
    --bt-fv-font: "Poppins", sans-serif;
    --bt-fv-text: #fff;
    --bt-fv-text-soft: #bbb;
    --bt-fv-accent: #ffb51b;
    --bt-fv-on-accent: #111;
    --bt-fv-card: #282828;
    --bt-fv-panel: #202020;
    --bt-fv-field: #111;
}
```

Deactivating the plugin does not delete votes. It only clears the leaderboard cache.

## How a fan votes

1. The page loads the leaderboard with no email. Session state comes from `GET /bt/v1/session` (`Cache-Control: no-store`), so a cached page shell still recognises a returning browser.
2. The fan enters an email and ticks the consent box. A new or unverified address gets a one-time link and the page shows "Check your inbox", with resend on a 60-second cooldown (at most 5 an hour for that address, 8 an hour for the IP). An address that already has `verified_at` set signs in immediately: the session cookie is set and the remaining votes are shown. That reveals that the address is verified. `POST /bt/v1/session` is limited to 30 attempts an hour per IP so the check cannot be hammered.
3. The link opens an uncached redirect on this site, sets `verified_at`, sets the session cookie, and sends the fan back to the same page without the token in the address bar. They can vote. The same browser keeps that session. On another device, typing the verified address signs in again without a second link. Set `bt_fan_vote_require_link_every_device` to true to send a link on every device instead.
4. A vote or a nomination spends one of the ten, and only after the email is verified. The pool is for the whole campaign. At zero the API refuses both.
5. Nominating a name that is already on the board, ignoring case, a leading "The", punctuation, or "&" versus "and", votes for that artist instead of adding a duplicate. A close spelling such as "Lewis Capaldy" or "Paulo Nutini", or the same words reversed ("Brooks Johnny" for "Johnny Brooks"), asks "Did you mean …?" and spends nothing until the fan confirms they want a new name. A genuinely new name is saved for review and does not spend one of that fan's ten votes. It does not appear on the board. When an admin approves it, the artist opens with five votes (`bt_fan_vote_approved_seed_votes`). Nominating that same name again does not create a second artist and still does not spend a vote. The public suggestion list only includes published artists.
6. In wp-admin, **Approve** publishes the name and counts the votes already cast. The fan who first submitted it gets an email with a link back to the page they used. **Reject** hides it. Hiding a published artist still takes it off the board without deleting its votes.
7. Once that email has at least one public vote, the left column shows "Share your picks" under the email panel. The line lists their artists, most votes first, and leaves hidden artists out. It updates with the session after each vote. Facebook and LinkedIn only accept a URL, so those buttons copy the sentence and open the share page for this URL. Instagram has no web share URL: the button copies the sentence (on a narrow screen it uses the device share sheet when the browser offers one). "Share" appears only when the browser has a share sheet. "Copy my votes" copies the sentence. Nothing here calls a platform SDK or adds tracking.

The session is an HttpOnly `SameSite=Lax` cookie named `bt_fan_vote_session`, valid for 30 days. It is set when a magic link is opened, and also when a verified address is entered again. The verify response and that immediate sign-in include a signed token so a non-browser client can send `X-BT-Fan-Vote-Token`. The token carries a voter id and an expiry, not the email address.

## Email checks

`EmailValidator` runs a fixed pipeline. Extra rules can be inserted with `addCheck()` or the `bt_fan_vote_email_validator` filter. The rate-limit step stays last, so a rejected address does not use up the IP allowance.

| Step | What it does |
| --- | --- |
| Syntax | `is_email()` inside WordPress |
| Normalise | Lowercase, strip `+tags`, and for Gmail/Googlemail strip dots and map `googlemail.com` to `gmail.com` |
| Junk local parts | `test`, `asdf`, `noreply`, `admin`, and similar role or keyboard-mash names. Dots, hyphens, underscores, and a trailing number are ignored, so `no.reply123` matches `noreply` |
| Disposable domains | `data/disposable-domains.txt`, including subdomains of a listed domain |
| Mail host | MX, or an A/AAAA record when there is no MX. If PHP has no DNS functions at all, this step fails open |
| New-email rate limit | 5 new emails per IP per hour, stored in a transient. Returning voters are not counted |

Consent is required the first time an email is seen. It is stored on the voter row.

The IP is not stored raw. The plugin keeps `hash_hmac('sha256', $ip, wp_salt('auth'))`. Only `REMOTE_ADDR` is read automatically. Behind a trusted proxy, pass the client address through `bt_fan_vote_client_ip`.

Turnstile is still a later step. The mail link is in place:

- **Turnstile.** `bt_fan_vote_verify_human` receives `(true, $request)` on session start. Return `false` or a `WP_Error` after siteverify fails.
- **Magic link.** A new or unverified address gets one `wp_mail` link. The raw token is 32 random bytes; the database stores only its SHA-256 hash. It expires in 45 minutes, is single-use, and is compared with `hash_equals`. The return URL has to be on this site. Once `verified_at` is set, entering that address again opens the session and does not send another link. `bt_fan_vote_require_link_every_device` (default false) turns that off and sends a link every time. Subject, HTML, plain text, From address, and From name are filtered: `bt_fan_vote_mail_subject`, `bt_fan_vote_mail_html`, `bt_fan_vote_mail_text`, `bt_fan_vote_mail_from_address`, `bt_fan_vote_mail_from_name`. `bt_fan_vote_voter_registered` still fires when a voter row is first created.
- **Hold unconfirmed ballots.** `bt_fan_vote_default_vote_status` receives `('counted', $voterId)`. Return `pending` and those rows stay in the audit table but drop off the leaderboard. `expires_at` is already on the vote row for a later expiry job. Phase 1 writes `counted` and a null expiry, so current votes show immediately.
- **Share text.** `bt_fan_vote_share_text` receives `I voted for %1$s in Black Tartan's You Pick The Lineup. Pick yours: %2$s`. `%1$s` is the joined public artist names and `%2$s` is the page URL. The filtered string is also the shortcode's `data-share-template` attribute, which the script reads first. Open Graph title and image for that shared URL are Rank Math's job. This plugin does not print `og:` tags.
- **Nomination approval.** Approving a name emails the fan who submitted it. Subject, plain text, and HTML are filtered: `bt_fan_vote_approval_mail_subject`, `bt_fan_vote_approval_mail_text`, `bt_fan_vote_approval_mail_html`. Each receives the address, the page URL, and the artist name. The link is the page they nominated from (`return_url` on `POST /bt/v1/nominate`, kept only when it is on this site). From address and From name use the same filters as the magic link. Merging a duplicate into an existing artist moves the vote rows and does not send email.
- **Daily digest.** wp-admin has a notification email (empty uses the WordPress admin email) and a send time, default 20:00 in the site timezone (`wp_timezone`). A daily WP-Cron event, `bt_fan_vote_pending_digest`, sends the count of names waiting for review, each name with its vote count and submission time, and a link to the review screen. Zero waiting names sends nothing. The date of the last run is stored so the same day does not send twice. Changing the time reschedules the event. Deactivating the plugin clears it. Subject, plain text, HTML, and recipient are filtered: `bt_fan_vote_digest_subject`, `bt_fan_vote_digest_text`, `bt_fan_vote_digest_html`, `bt_fan_vote_digest_recipient`.
- **WP-Cron timing.** WordPress cron runs when someone visits the site, so a quiet site can miss 20:00. On xCloud, add a server cron every 5 to 15 minutes that runs `wp cron event run --due-now` from the WordPress directory, and set `DISABLE_WP_CRON` to true in `wp-config.php` so visits do not also fire it.
- **Close names.** `bt_fan_vote_match_ratio` (default `0.34`), `bt_fan_vote_match_distance` (default `2`), and `bt_fan_vote_match_similar` (default `80`) set how near a spelling has to be. Sound-alikes use `metaphone` as well as Levenshtein.

## REST API

Namespace: `bt/v1`. Writing requires the WordPress REST nonce (`X-WP-Nonce`, action `wp_rest`). No WordPress capability is required. Reading the leaderboard does not require a nonce.

| Method | Route | Body / query | Result |
| --- | --- | --- | --- |
| `GET` | `/bt/v1/leaderboard` | — | `{ artists: [{ id, name, genre, votes, source }] }` |
| `POST` | `/bt/v1/session` | `{ email, consent, return_url }` | Verified address: the session, remaining votes, and a token. New or unverified address: `{ status: "check_inbox", sent, retry_after }`. Limited to 30 attempts an hour per IP |
| `POST` | `/bt/v1/verify` | `{ token }` | Consumes a magic link, sets the cookie, and returns the verified session. The email link itself is `/?bt_fv_token=`, which redirects here in the browser |
| `GET` | `/bt/v1/session` | Cookie or `X-BT-Fan-Vote-Token` | The balance for the signed-in voter, plus `your_votes` (artist, count, nominated, hidden). Only that voter. Unverified cookies are refused |
| `POST` | `/bt/v1/session/logout` | — | Clears the cookie |
| `POST` | `/bt/v1/vote` | `{ artist_id }` | Spends one vote |
| `POST` | `/bt/v1/nominate` | `{ name, return_url, confirm }` | Spends one vote. A new name comes back with `review: true` and stays off the board until an admin approves it. A close spelling comes back as `suggestions` and spends nothing until `confirm` is true. `return_url` is kept only when it is on this site |
| `GET` | `/bt/v1/suggest` | `q` | Up to three published artists whose names are close to `q`. Names still in review are not included |

Leaderboard totals are cached in one transient for five minutes and deleted when a vote or nomination lands. The public response is `Cache-Control: no-store`; the transient is the cache that matters.

Useful status codes: `400` validation, `401` no session, `403` bad nonce or a future human-check failure, `404` unknown or hidden artist, `409` no votes left, `429` too many new emails from one IP.

## Data model

Schema version is stored in the option `bt_fan_vote_db_version` (currently `6`). `dbDelta` runs on activation and again on `plugins_loaded` if that option does not match or the voters table is gone. Version 2 removes the `city` column (`ALTER TABLE ... DROP COLUMN`, because `dbDelta` will not). Version 3 adds `{prefix}bt_fan_login_tokens` for magic-link hashes. Version 4 adds `page_url` on artists, the page a nomination was submitted from. Version 5 rebuilds `name_key` as the normalised duplicate key (lowercase, accents and punctuation removed, a leading "the" dropped, `&` read as "and"). That column is already unique, so it is indexed. Version 6 adds `seed_votes`, the opening tally an approved nomination starts with.

All three tables use `$wpdb->prefix` and InnoDB.

**`{prefix}bt_fan_voters`**

- `email_normalized` unique, `email_original` as typed (trimmed)
- `votes_used` — the campaign counter
- `consent`
- `verified_at` nullable until a magic link is used. Votes and nominations require it
- `ip_hash`
- `created_at`, `updated_at` in UTC

**`{prefix}bt_fan_votes`** — one row per spend, including nominations

- `voter_id`, `artist_id`
- `status` (`counted` or, later, `pending`)
- `is_nomination`
- `created_at`, `expires_at` nullable

The leaderboard counts rows where `status = 'counted'` and `expires_at` is null or still in the future.

**`{prefix}bt_fan_login_tokens`**

- `token_hash` unique SHA-256 of the link secret. The secret itself is not stored
- `return_url` same-site page to open after the click
- `expires_at`, `used_at` nullable. A used or expired row cannot be claimed again

**`{prefix}bt_fan_artists`**

- `name`, `name_key` (unique normalised key used to catch exact duplicates such as "The Snuts" and "Snuts")
- `genre`, `status` (`published` or `hidden`), `source` (`seed` or `nomination`)
- `nominated_by` nullable voter id

### Vote cap

Taking a vote is one transaction:

```sql
UPDATE {prefix}bt_fan_voters
SET votes_used = votes_used + 1, updated_at = %s
WHERE id = %d AND votes_used < %d
```

If that updates anything other than one row, nothing is inserted. If the following insert throws, the transaction rolls back and `votes_used` returns to its previous value. Two requests that both read "9 used" cannot both commit: InnoDB locks the voter row, and the second update no longer matches `votes_used < 10`.

The default limit is 10. `bt_fan_vote_vote_limit` can change it; the same number is passed into the `UPDATE`.

## Admin

**Fan vote** in the dashboard (administrators only):

- Voter count, counted votes, and the sum of `votes_used`
- Each artist with their vote total
- Hide / show, which drops or restores them on the public board
- CSV export of voters and of votes (cells that start with `=`, `+`, `-`, or `@` are prefixed so a spreadsheet does not treat them as formulas)
- The uninstall checkbox described below

## Uninstall

`uninstall.php` **keeps the tables** unless an administrator ticks **Drop the voter, vote, and artist tables when this plugin is deleted**, saves, and then deletes the plugin.

That is off by default so removing the plugin during a campaign does not throw away the votes. Rate-limit transients expire on their own within an hour; a dropping uninstall also deletes `bt_fv_` transients.

## Development tests

```bash
composer install
composer test
```

PHPUnit covers:

- email normalisation (Gmail dots, `+tags`, `googlemail.com`)
- the validator pipeline, including disposable domains, junk local parts, DNS, the rate limit, and an extra plugged-in check
- the bundled blocklist (common throwaway domains are present; Gmail, Outlook, Hotmail, and iCloud are not)
- the shared 10-vote pool, nominations, hidden artists, pending rows that do not affect totals, and rollback when the insert fails
- the conditional `UPDATE` against SQLite, including a rolled-back consume
- leaderboard ordering, cache invalidation, session tokens, and the seeded lineup

`bin/smoke.php` is the WordPress check:

```bash
wp eval-file bin/smoke.php
```

### Manual pass on a local site

1. Activate the plugin and confirm the three `bt_fan_*` tables exist and are InnoDB.
2. Add `[bt_fan_vote]` to a page. The six artists show at zero votes before any email is entered.
3. `fan@mailinator.com` and `not-an-email` are rejected. `noreply@gmail.com` is rejected.
4. A normal inbox plus the consent box shows "Check your inbox". The message does not open a voting session yet.
5. Open the link from the mail catcher. The browser returns to the same page, the token is gone from the address bar, and "10 votes left" is shown. Cast two votes. Reload. The balance is 8.
6. Open a private window, enter the same address with a dot or a `+tag` if it is Gmail. The balance matches.
7. Spend the rest of the ten votes. The next vote and the next nomination are refused, and the refused name does not appear.
8. With a second address, nominate a new band. They appear on the board with 1 vote. Nominating that name in a different capitalisation adds another vote and does not create a second artist.
9. In **Fan vote**, hide that band. The public board drops them. Export both CSVs.
10. Leave the uninstall box unchecked, delete the plugin, and confirm the tables are still there. Reinstall, tick the box, save, delete again, and confirm the tables are gone.

## Hooks

| Hook | Role |
| --- | --- |
| `bt_fan_vote_verify_human` | Phase 2 Turnstile. Default `true` |
| `bt_fan_vote_voter_registered` | Phase 2 confirmation mail |
| `bt_fan_vote_default_vote_status` | `counted` now, `pending` when mail confirmation should hide a ballot |
| `bt_fan_vote_vote_limit` | Default `10` |
| `bt_fan_vote_new_email_rate_limit` | Default `5` new emails per IP per hour |
| `bt_fan_vote_junk_local_parts` | Replace or extend the local-part blocklist |
| `bt_fan_vote_email_validator` | Add checks on the `EmailValidator` instance |
| `bt_fan_vote_client_ip` | Supply the client IP when `REMOTE_ADDR` is the proxy |
| `bt_fan_vote_enqueue_poppins` | Default `false`. Return `true` to load Poppins (400 and 700) from Google Fonts when the site has not already enqueued it |
| `bt_fan_vote_mail_subject` | Magic-link subject. Receives the address and the URL |
| `bt_fan_vote_mail_html` | HTML body |
| `bt_fan_vote_mail_text` | Plain-text body |
| `bt_fan_vote_mail_from_address` | From address. Defaults to the site admin email |
| `bt_fan_vote_mail_from_name` | From name. Defaults to the site name |
| `bt_fan_vote_magic_link_created` | Action fired with the verify URL just before `wp_mail` |
| `bt_fan_vote_require_link_every_device` | Default `false`. Return `true` to email a fresh link on every sign-in, including addresses that are already verified |

## Email delivery

`wp_mail` needs a working mail transport. On the Black Tartan site that is FluentSMTP (or whichever SMTP plugin is connected). Without it, the inbox state still appears but nothing arrives.

Locally, point WordPress at a mail catcher (MailHog, Mailpit, or `wp-mail-smtp` logging) and add this only if Poppins is not already on the site:

```php
add_filter('bt_fan_vote_enqueue_poppins', '__return_true');
```

The verification hop is `/?bt_fv_token=...`. It sends `Cache-Control: no-store` and tells LiteSpeed not to cache it, then redirects to the lineup page. The page shell may be cached; the browser then calls `GET /bt/v1/session` with `cache: 'no-store'`.

## Later phases

- Cloudflare Turnstile on session start
- Optionally keep new ballots `pending` until some later review, using `bt_fan_vote_default_vote_status` and `expires_at`
- Replace the shortcode with the BlockStudio block. Keep the block a client of `bt/v1`
- A fuller disposable-domain feed if the bundled list is too narrow
- Network/multisite activation is not set up; this build is one site
