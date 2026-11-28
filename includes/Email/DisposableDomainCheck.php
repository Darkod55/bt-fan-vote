<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

final class DisposableDomainCheck implements EmailCheck
{
    public function __construct(private DisposableDomainList $list)
    {
    }

    public function inspect(string $normalizedEmail, ValidationContext $context): ?ValidationFailure
    {
        $domain = $this->domain($normalizedEmail);
        if ($domain === '' || $this->list->contains($domain)) {
            return new ValidationFailure('disposable_email', 'Disposable email addresses are not allowed.');
        }

        return null;
    }

    private function domain(string $email): string
    {
        $at = strrchr($email, '@');

        return is_string($at) ? substr($at, 1) : '';
    }
}
