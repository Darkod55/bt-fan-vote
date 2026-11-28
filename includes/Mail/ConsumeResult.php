<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

final class ConsumeResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly ?int $voterId,
        public readonly ?string $returnUrl,
    ) {
    }

    public static function ok(int $voterId, string $returnUrl): self
    {
        return new self(true, $voterId, $returnUrl);
    }

    public static function invalid(?string $returnUrl = null): self
    {
        return new self(false, null, $returnUrl);
    }
}
