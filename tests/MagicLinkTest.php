<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Mail\LoginPolicy;
use BlackTartan\FanVote\Mail\MagicLinkService;
use BlackTartan\FanVote\Mail\MagicLinkToken;
use BlackTartan\FanVote\Mail\ReturnUrl;
use BlackTartan\FanVote\Mail\SendWindow;
use BlackTartan\FanVote\Mail\VerificationGate;
use BlackTartan\FanVote\Tests\Support\ArraySendLog;
use BlackTartan\FanVote\Tests\Support\FakeLinkMailer;
use BlackTartan\FanVote\Tests\Support\MemoryLoginTokenStore;
use BlackTartan\FanVote\Tests\Support\MemoryVoterStore;
use PHPUnit\Framework\TestCase;

final class MagicLinkTest extends TestCase
{
    public function test_token_is_random_and_only_the_hash_matches(): void
    {
        $one = MagicLinkToken::generate();
        $two = MagicLinkToken::generate();

        $this->assertNotSame($one, $two);
        $this->assertNotSame($one, MagicLinkToken::hash($one));
        $this->assertTrue(MagicLinkToken::matches($one, MagicLinkToken::hash($one)));
        $this->assertFalse(MagicLinkToken::matches($one . 'x', MagicLinkToken::hash($one)));
        $this->assertFalse((new VerificationGate())->allows(null));
        $this->assertFalse((new VerificationGate())->allows(''));
        $this->assertTrue((new VerificationGate())->allows('2026-01-01 00:00:00'));
    }

    public function test_link_is_single_use_and_expires(): void
    {
        $mailer = new FakeLinkMailer();
        $voters = new MemoryVoterStore();
        $voter = $voters->insert('fan@example.com', 'fan@example.com', true, 'ip');
        $service = $this->service($voters, $mailer);
        $now = strtotime('2026-06-01 12:00:00 UTC');

        $sent = $service->requestLink($voter->id, 'fan@example.com', 'https://blacktartan.test/lineup/', 'ip', $now);
        $this->assertTrue($sent['sent']);
        $this->assertNotNull($mailer->lastUrl);
        $raw = rawurldecode((string) preg_replace('/^.*bt_fv_token=/', '', (string) $mailer->lastUrl));

        $opened = $service->openLink($raw, $now + 60);
        $this->assertTrue($opened->ok);
        $this->assertSame($voter->id, $opened->voterId);
        $this->assertNotNull($voters->findById($voter->id)?->verifiedAt);

        $again = $service->openLink($raw, $now + 120);
        $this->assertFalse($again->ok);

        $mailer->lastUrl = null;
        $later = $service->requestLink($voter->id, 'fan@example.com', 'https://blacktartan.test/lineup/', 'ip', $now + 3600);
        $this->assertTrue($later['sent']);
        $second = rawurldecode((string) preg_replace('/^.*bt_fv_token=/', '', (string) $mailer->lastUrl));
        $expired = $service->openLink($second, $now + 3600 + 2701);
        $this->assertFalse($expired->ok);
        $this->assertSame('https://blacktartan.test/lineup/', $expired->returnUrl);
    }

    public function test_a_failed_send_cannot_be_redeemed_and_cooldown_blocks_the_next_one(): void
    {
        $mailer = new FakeLinkMailer();
        $mailer->accept = false;
        $voters = new MemoryVoterStore();
        $voter = $voters->insert('fan@example.com', 'fan@example.com', true, 'ip');
        $service = $this->service($voters, $mailer);
        $now = 1_700_000_000;

        $failed = $service->requestLink($voter->id, 'fan@example.com', 'https://blacktartan.test/lineup/', 'ip', $now);
        $this->assertFalse($failed['sent']);
        $raw = rawurldecode((string) preg_replace('/^.*bt_fv_token=/', '', (string) $mailer->lastUrl));
        $this->assertFalse($service->openLink($raw, $now + 5)->ok);

        $mailer->accept = true;
        $cooled = $service->requestLink($voter->id, 'fan@example.com', 'https://blacktartan.test/lineup/', 'ip', $now + 10);
        $this->assertFalse($cooled['sent']);
        $this->assertGreaterThan(0, $cooled['retry_after']);
    }

    public function test_send_window_allows_five_per_hour_after_the_cooldown(): void
    {
        $window = new SendWindow(60, 5);
        $start = 1_700_000_000;
        $sent = [];
        for ($i = 0; $i < 5; $i++) {
            $now = $start + ($i * 61);
            $this->assertTrue($window->evaluate($sent, $now)['allowed']);
            $sent[] = $now;
        }

        $blocked = $window->evaluate($sent, $start + (5 * 61));
        $this->assertFalse($blocked['allowed']);
        $this->assertSame(30, $window->evaluate($sent, $sent[4] + 30)['retry_after']);
    }

    public function test_a_verified_address_skips_the_link_unless_every_device_must_confirm(): void
    {
        $policy = new LoginPolicy();

        $this->assertTrue($policy->needsMagicLink(null, false));
        $this->assertTrue($policy->needsMagicLink('', false));
        $this->assertFalse($policy->needsMagicLink('2026-06-01 12:00:00', false));
        $this->assertTrue($policy->needsMagicLink('2026-06-01 12:00:00', true));
    }

    public function test_return_url_stays_on_the_site_and_drops_the_token(): void
    {
        $home = 'https://blacktartan.test/';

        $this->assertSame(
            'https://blacktartan.test/lineup/',
            ReturnUrl::clean('https://blacktartan.test/lineup/?bt_fv_token=abc&bt_fv_link=invalid', $home)
        );
        $this->assertSame($home, ReturnUrl::clean('https://evil.test/lineup/', $home));
        $this->assertSame($home, ReturnUrl::clean('javascript:alert(1)', $home));
    }

    private function service(MemoryVoterStore $voters, FakeLinkMailer $mailer): MagicLinkService
    {
        return new MagicLinkService(
            new MemoryLoginTokenStore(),
            $voters,
            new ArraySendLog(),
            new ArraySendLog(),
            new SendWindow(60, 5),
            new SendWindow(60, 8),
            $mailer,
            'https://blacktartan.test/?bt_fv_token=',
            2700
        );
    }
}
