<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * Caps how many brand-new emails one IP can register. Known voters skip this.
 */
final class RateLimitCheck implements EmailCheck
{
    public function __construct(private RateLimiter $limiter)
    {
    }

    public function inspect(string $normalizedEmail, ValidationContext $context): ?ValidationFailure
    {
        if (!$context->isNewEmail) {
            return null;
        }

        $bucket = $context->ipHash !== '' ? $context->ipHash : 'unknown';
        if ($this->limiter->allow($bucket)) {
            return null;
        }

        return new ValidationFailure(
            'rate_limited',
            'Too many new emails from this network. Try again in a little while.'
        );
    }
}
