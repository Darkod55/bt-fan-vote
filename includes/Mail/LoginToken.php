<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

final class LoginToken
{
    public function __construct(
        public readonly int $id,
        public readonly int $voterId,
        public readonly string $tokenHash,
        public readonly string $returnUrl,
        public readonly string $expiresAt,
        public ?string $usedAt,
    ) {
    }
}
