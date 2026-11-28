<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

final class MailHostCheck implements EmailCheck
{
    public function __construct(private DnsResolver $dns)
    {
    }

    public function inspect(string $normalizedEmail, ValidationContext $context): ?ValidationFailure
    {
        $at = strrchr($normalizedEmail, '@');
        $domain = is_string($at) ? substr($at, 1) : '';
        if ($domain === '' || !$this->dns->hasMailExchange($domain)) {
            return new ValidationFailure(
                'no_mail_host',
                'We could not verify that email domain. Use a regular inbox.'
            );
        }

        return null;
    }
}
