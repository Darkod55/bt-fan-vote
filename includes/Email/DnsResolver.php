<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

interface DnsResolver
{
    /**
     * True when the domain publishes an MX record or, failing that, an A/AAAA record.
     */
    public function hasMailExchange(string $domain): bool;
}
