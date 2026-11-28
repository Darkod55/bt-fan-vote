<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Email\BuiltinSyntaxChecker;
use BlackTartan\FanVote\Email\DisposableDomainList;
use BlackTartan\FanVote\Email\EmailNormalizer;
use BlackTartan\FanVote\Email\EmailValidator;
use BlackTartan\FanVote\Session\SessionService;
use BlackTartan\FanVote\Tests\Support\ArrayRateLimiter;
use BlackTartan\FanVote\Tests\Support\MapDns;
use BlackTartan\FanVote\Tests\Support\MemoryVoterStore;
use PHPUnit\Framework\TestCase;

final class SessionServiceTest extends TestCase
{
    private string $listPath;

    private ArrayRateLimiter $limiter;

    private MemoryVoterStore $voters;

    private SessionService $sessions;

    protected function setUp(): void
    {
        require_once __DIR__ . '/Support/Fakes.php';
        require_once __DIR__ . '/Support/MemoryStores.php';

        $this->listPath = tempnam(sys_get_temp_dir(), 'bt-disp');
        $this->assertNotFalse($this->listPath);
        file_put_contents($this->listPath, "mailinator.com\n");

        $this->limiter = new ArrayRateLimiter(5);
        $this->voters = new MemoryVoterStore();
        $validator = EmailValidator::withDefaults(
            new EmailNormalizer(),
            new BuiltinSyntaxChecker(),
            new DisposableDomainList($this->listPath),
            new MapDns([]),
            $this->limiter
        );
        $this->sessions = new SessionService($validator, $this->voters, 10);
    }

    protected function tearDown(): void
    {
        @unlink($this->listPath);
    }

    public function test_new_email_starts_with_ten_votes_and_unverified_status(): void
    {
        $result = $this->sessions->start('  Fan.One+x@GoogleMail.com ', true, 'ip-a');

        $this->assertTrue($result->ok);
        $this->assertTrue($result->created);
        $this->assertSame(10, $result->votesRemaining);
        $this->assertNotNull($result->voter);
        $this->assertSame('fanone@gmail.com', $result->voter->emailNormalized);
        $this->assertSame('Fan.One+x@GoogleMail.com', $result->voter->emailOriginal);
        $this->assertSame(0, $result->voter->votesUsed);
        $this->assertTrue($result->voter->consent);
        $this->assertNull($result->voter->verifiedAt);
        $this->assertSame('ip-a', $result->voter->ipHash);
    }

    public function test_returning_alias_keeps_the_remaining_balance(): void
    {
        $first = $this->sessions->start('fanone@gmail.com', true, 'ip-a');
        $this->assertNotNull($first->voter);
        $first->voter->votesUsed = 3;

        $again = $this->sessions->start('Fan.One+later@gmail.com', false, 'ip-b');

        $this->assertTrue($again->ok);
        $this->assertFalse($again->created);
        $this->assertSame(7, $again->votesRemaining);
        $this->assertSame($first->voter->id, $again->voter?->id);
        $this->assertSame('ip-b', $again->voter?->ipHash);
        $this->assertSame(1, $this->limiter->counts['ip-a'] ?? 0);
    }

    public function test_rejects_invalid_disposable_and_junk_addresses_without_creating_a_voter(): void
    {
        $this->assertSame('invalid_email', $this->sessions->start('nope', true, 'ip')->code);
        $this->assertSame('disposable_email', $this->sessions->start('fan@mailinator.com', true, 'ip')->code);
        $this->assertSame('junk_email', $this->sessions->start('noreply@example.com', true, 'ip')->code);
        $this->assertNull($this->voters->findByEmail('fan@mailinator.com'));
        $this->assertNull($this->voters->findByEmail('noreply@example.com'));
        $this->assertSame([], $this->limiter->counts);
    }

    public function test_consent_is_required_for_a_new_email_and_does_not_burn_the_rate_limit(): void
    {
        $result = $this->sessions->start('fan@example.com', false, 'ip');

        $this->assertSame('consent_required', $result->code);
        $this->assertFalse($result->created);
        $this->assertNull($this->voters->findByEmail('fan@example.com'));
        $this->assertSame([], $this->limiter->counts);
    }

    public function test_new_email_rate_limit_is_per_ip_and_does_not_lock_out_a_known_voter(): void
    {
        $this->assertTrue($this->sessions->start('known@example.com', true, 'shared-ip')->ok);

        for ($i = 1; $i <= 4; $i++) {
            $this->assertTrue($this->sessions->start('new' . $i . '@example.com', true, 'shared-ip')->ok);
        }

        $blocked = $this->sessions->start('new5@example.com', true, 'shared-ip');
        $this->assertSame('rate_limited', $blocked->code);
        $this->assertNull($this->voters->findByEmail('new5@example.com'));

        $returning = $this->sessions->start('known@example.com', true, 'shared-ip');
        $this->assertTrue($returning->ok);
        $this->assertFalse($returning->created);
        $this->assertSame(10, $returning->votesRemaining);
    }
}
