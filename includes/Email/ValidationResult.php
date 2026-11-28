<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

final class ValidationResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $normalized,
        public readonly string $code,
        public readonly string $message,
    ) {
    }

    public static function success(string $normalized): self
    {
        return new self(true, $normalized, '', '');
    }

    public static function fail(string $code, string $message): self
    {
        return new self(false, '', $code, $message);
    }
}
