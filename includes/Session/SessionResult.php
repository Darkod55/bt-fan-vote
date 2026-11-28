<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Session;

use BlackTartan\FanVote\Voting\Voter;

defined('ABSPATH') || exit;

final class SessionResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $code,
        public readonly ?Voter $voter,
        public readonly bool $created,
        public readonly int $votesRemaining,
        public readonly string $message = '',
    ) {
    }

    public static function created(Voter $voter, int $remaining): self
    {
        return new self(true, 'ok', $voter, true, $remaining);
    }

    public static function existing(Voter $voter, int $remaining): self
    {
        return new self(true, 'ok', $voter, false, $remaining);
    }

    public static function fail(string $code, string $message): self
    {
        return new self(false, $code, null, false, 0, $message);
    }
}
