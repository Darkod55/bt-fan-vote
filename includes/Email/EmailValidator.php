<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * Phase-1 email gate.
 *
 * Checks run in order: syntax, normalisation, then each EmailCheck.
 * The rate-limit check stays last, including checks added later with addCheck(),
 * so a rejected address does not burn the IP allowance.
 *
 * TODO(phase-2): Cloudflare Turnstile is intentionally not in this class.
 * Hook `bt_fan_vote_verify_human` from the REST session endpoint.
 * TODO(phase-2): confirmation mail is a separate step. Leave verified_at null
 * and switch new ballots to status "pending" when that lands.
 */
final class EmailValidator
{
    /**
     * @param list<EmailCheck> $checks
     */
    public function __construct(
        private EmailNormalizer $normalizer,
        private SyntaxChecker $syntax,
        private array $checks,
    ) {
    }

    public static function withDefaults(
        EmailNormalizer $normalizer,
        SyntaxChecker $syntax,
        DisposableDomainList $disposable,
        DnsResolver $dns,
        RateLimiter $rateLimiter,
        array $junkLocals = JunkLocalPartCheck::DEFAULTS,
    ): self {
        return new self($normalizer, $syntax, [
            new JunkLocalPartCheck($junkLocals),
            new DisposableDomainCheck($disposable),
            new MailHostCheck($dns),
            new RateLimitCheck($rateLimiter),
        ]);
    }

    public function addCheck(EmailCheck $check): void
    {
        $rateLimit = null;
        $checks = [];
        foreach ($this->checks as $existing) {
            if ($existing instanceof RateLimitCheck) {
                $rateLimit = $existing;
                continue;
            }
            $checks[] = $existing;
        }
        $checks[] = $check;
        if ($rateLimit !== null) {
            $checks[] = $rateLimit;
        }
        $this->checks = $checks;
    }

    public function validate(string $raw, ValidationContext $context): ValidationResult
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || mb_strlen($trimmed) > 190 || !$this->syntax->isValid($trimmed)) {
            return ValidationResult::fail('invalid_email', 'Enter a valid email address.');
        }

        $normalized = $this->normalizer->normalize($trimmed);
        if (
            $normalized === null
            || mb_strlen($normalized) > 190
            || !$this->syntax->isValid($normalized)
        ) {
            return ValidationResult::fail('invalid_email', 'Enter a valid email address.');
        }

        foreach ($this->checks as $check) {
            $failure = $check->inspect($normalized, $context);
            if ($failure !== null) {
                return ValidationResult::fail($failure->code, $failure->message);
            }
        }

        return ValidationResult::success($normalized);
    }
}
