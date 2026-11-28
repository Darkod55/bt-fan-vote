<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests\Support;

use BlackTartan\FanVote\Email\DnsResolver;
use BlackTartan\FanVote\Email\RateLimiter;

final class MapDns implements DnsResolver
{
    /**
     * @param array<string,bool> $records
     */
    public function __construct(private array $records, private bool $default = true)
    {
    }

    public function hasMailExchange(string $domain): bool
    {
        return $this->records[strtolower($domain)] ?? $this->default;
    }
}

final class ArrayRateLimiter implements RateLimiter
{
    /** @var array<string,int> */
    public array $counts = [];

    public function __construct(private int $limit = 5)
    {
    }

    public function allow(string $bucket): bool
    {
        $next = ($this->counts[$bucket] ?? 0) + 1;
        $this->counts[$bucket] = $next;

        return $next <= $this->limit;
    }
}
