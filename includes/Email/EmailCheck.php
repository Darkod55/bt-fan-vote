<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * One step in the email pipeline. Add another implementation to tighten the rules later.
 */
interface EmailCheck
{
    public function inspect(string $normalizedEmail, ValidationContext $context): ?ValidationFailure;
}
