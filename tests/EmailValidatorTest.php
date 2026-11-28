<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Email\BuiltinSyntaxChecker;
use BlackTartan\FanVote\Email\DisposableDomainList;
use BlackTartan\FanVote\Email\DnsResolver;
use BlackTartan\FanVote\Email\EmailCheck;
use BlackTartan\FanVote\Email\EmailNormalizer;
use BlackTartan\FanVote\Email\EmailValidator;
use BlackTartan\FanVote\Email\ValidationContext;
use BlackTartan\FanVote\Email\ValidationFailure;
use BlackTartan\FanVote\Tests\Support\ArrayRateLimiter;
use BlackTartan\FanVote\Tests\Support\MapDns;
use PHPUnit\Framework\TestCase;

final class EmailValidatorTest extends TestCase
{
    private string $listPath;

    protected function setUp(): void
    {
        $this->listPath = tempnam(sys_get_temp_dir(), 'bt-disp');
        $this->assertNotFalse($this->listPath);
        file_put_contents($this->listPath, "# comment\n\nmailinator.com\nguerrillamail.com\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->listPath);
    }

    public function test_accepts_a_normalised_personal_address(): void
    {
        $result = $this->validator()->validate(
            '  John.Doe+tour@GoogleMail.com ',
            new ValidationContext('ip-1', true)
        );

        $this->assertTrue($result->ok);
        $this->assertSame('johndoe@gmail.com', $result->normalized);
        $this->assertSame('', $result->code);
    }

    public function test_rejects_syntax_junk_disposable_and_missing_mail_host(): void
    {
        $validator = $this->validator();

        $this->assertSame('invalid_email', $validator->validate('not-an-email', new ValidationContext('ip', true))->code);
        $this->assertSame('junk_email', $validator->validate('test@gmail.com', new ValidationContext('ip', true))->code);
        $this->assertSame('junk_email', $validator->validate('asdf123@outlook.com', new ValidationContext('ip', true))->code);
        $this->assertSame('junk_email', $validator->validate('No-Reply@outlook.com', new ValidationContext('ip', true))->code);
        $this->assertSame('junk_email', $validator->validate('no.reply123@outlook.com', new ValidationContext('ip', true))->code);
        $this->assertSame('junk_email', $validator->validate('A.S.D.F@gmail.com', new ValidationContext('ip', true))->code);
        $this->assertSame('junk_email', $validator->validate('zzzz@gmail.com', new ValidationContext('ip', true))->code);
        $this->assertSame('disposable_email', $validator->validate('fan@mailinator.com', new ValidationContext('ip', true))->code);
        $this->assertSame('disposable_email', $validator->validate('fan@spam.mailinator.com', new ValidationContext('ip', true))->code);
        $this->assertSame('no_mail_host', $validator->validate('fan@nomx.test', new ValidationContext('ip', true))->code);
    }

    public function test_does_not_treat_ordinary_addresses_as_junk(): void
    {
        $result = $this->validator()->validate('contest@example.com', new ValidationContext('ip', true));
        $this->assertTrue($result->ok);
        $this->assertSame('contest@example.com', $result->normalized);

        $short = $this->validator()->validate('aaa@example.com', new ValidationContext('ip', true));
        $this->assertTrue($short->ok);
    }

    public function test_junk_and_disposable_checks_run_before_dns_or_rate_limit(): void
    {
        $limiter = new ArrayRateLimiter(5);
        $dns = new class implements DnsResolver {
            public function hasMailExchange(string $domain): bool
            {
                throw new \RuntimeException('DNS should not be queried for ' . $domain);
            }
        };
        $validator = EmailValidator::withDefaults(
            new EmailNormalizer(),
            new BuiltinSyntaxChecker(),
            new DisposableDomainList($this->listPath),
            $dns,
            $limiter
        );

        $this->assertSame('junk_email', $validator->validate('admin@gmail.com', new ValidationContext('ip', true))->code);
        $this->assertSame('disposable_email', $validator->validate('fan@guerrillamail.com', new ValidationContext('ip', true))->code);
        $this->assertSame([], $limiter->counts);
    }

    public function test_rate_limit_applies_only_to_new_emails(): void
    {
        $limiter = new ArrayRateLimiter(2);
        $validator = $this->validator($limiter);

        $this->assertTrue($validator->validate('one@example.com', new ValidationContext('ip', true))->ok);
        $this->assertTrue($validator->validate('two@example.com', new ValidationContext('ip', true))->ok);
        $blocked = $validator->validate('three@example.com', new ValidationContext('ip', true));
        $this->assertSame('rate_limited', $blocked->code);

        $returning = $validator->validate('someone@example.com', new ValidationContext('ip', false));
        $this->assertTrue($returning->ok);
    }

    public function test_extra_checks_can_be_added_and_run_before_the_rate_limit(): void
    {
        $limiter = new ArrayRateLimiter(5);
        $validator = $this->validator($limiter);
        $validator->addCheck(new class implements EmailCheck {
            public function inspect(string $normalizedEmail, ValidationContext $context): ?ValidationFailure
            {
                if (str_ends_with($normalizedEmail, '@blocked.test')) {
                    return new ValidationFailure('custom_block', 'Blocked by a later rule.');
                }

                return null;
            }
        });

        $result = $validator->validate('person@blocked.test', new ValidationContext('ip', true));

        $this->assertSame('custom_block', $result->code);
        $this->assertSame([], $limiter->counts);
    }

    public function test_bundled_blocklist_includes_common_disposable_domains_only(): void
    {
        $list = DisposableDomainList::bundled();

        $this->assertTrue($list->contains('mailinator.com'));
        $this->assertTrue($list->contains('yopmail.com'));
        $this->assertTrue($list->contains('guerrillamail.com'));
        $this->assertTrue($list->contains('spam.mailinator.com'));
        $this->assertFalse($list->contains('gmail.com'));
        $this->assertFalse($list->contains('googlemail.com'));
        $this->assertFalse($list->contains('outlook.com'));
        $this->assertFalse($list->contains('hotmail.com'));
        $this->assertFalse($list->contains('icloud.com'));
    }

    private function validator(?ArrayRateLimiter $limiter = null): EmailValidator
    {
        return EmailValidator::withDefaults(
            new EmailNormalizer(),
            new BuiltinSyntaxChecker(),
            new DisposableDomainList($this->listPath),
            new MapDns(['nomx.test' => false]),
            $limiter ?? new ArrayRateLimiter(20)
        );
    }
}
