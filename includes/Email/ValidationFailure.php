<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

final class ValidationFailure
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
    ) {
    }
}
