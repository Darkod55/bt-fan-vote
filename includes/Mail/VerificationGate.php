<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * A vote or nomination is allowed only after verified_at is set.
 */
final class VerificationGate
{
    public function allows(?string $verifiedAt): bool
    {
        return $verifiedAt !== null && $verifiedAt !== '';
    }
}
