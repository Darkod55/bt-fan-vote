<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests\Support;

use BlackTartan\FanVote\Mail\LoginToken;
use BlackTartan\FanVote\Mail\LoginTokenStore;
use BlackTartan\FanVote\Mail\SendLog;

final class MemoryLoginTokenStore implements LoginTokenStore
{
    /** @var array<int,LoginToken> */
    private array $byId = [];

    private int $next = 1;

    public function issue(int $voterId, string $tokenHash, string $returnUrl, string $expiresAt, string $now): LoginToken
    {
        foreach ($this->byId as $id => $token) {
            if ($token->voterId === $voterId && $token->usedAt === null) {
                $token->usedAt = $now;
                $this->byId[$id] = $token;
            }
        }

        $token = new LoginToken($this->next++, $voterId, $tokenHash, $returnUrl, $expiresAt, null);
        $this->byId[$token->id] = $token;

        return $token;
    }

    public function findByHash(string $tokenHash): ?LoginToken
    {
        foreach ($this->byId as $token) {
            if (hash_equals($token->tokenHash, $tokenHash)) {
                return $token;
            }
        }

        return null;
    }

    public function claim(int $id, string $now): bool
    {
        $token = $this->byId[$id] ?? null;
        if ($token === null || $token->usedAt !== null || $token->expiresAt <= $now) {
            return false;
        }

        $token->usedAt = $now;
        $this->byId[$id] = $token;

        return true;
    }
}

final class ArraySendLog implements SendLog
{
    /** @var array<string,list<int>> */
    private array $buckets = [];

    public function timestamps(string $bucket): array
    {
        return $this->buckets[$bucket] ?? [];
    }

    public function record(string $bucket, int $now): void
    {
        $this->buckets[$bucket][] = $now;
    }
}

final class FakeLinkMailer implements \BlackTartan\FanVote\Mail\LinkMailer
{
    public bool $accept = true;

    public ?string $lastUrl = null;

    public function send(string $to, string $url): bool
    {
        $this->lastUrl = $url;

        return $this->accept;
    }
}
