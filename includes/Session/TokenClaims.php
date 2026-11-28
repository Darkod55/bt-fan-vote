<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Session;

defined('ABSPATH') || exit;

final class TokenClaims
{
    public function __construct(
        public readonly int $voterId,
        public readonly int $expiresAt,
    ) {
    }
}
