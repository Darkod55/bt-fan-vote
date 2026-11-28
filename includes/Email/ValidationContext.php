<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

final class ValidationContext
{
    public function __construct(
        public readonly string $ipHash,
        public readonly bool $isNewEmail,
    ) {
    }
}
