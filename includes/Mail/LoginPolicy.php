<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * A verified address signs in immediately unless every device must use a link.
 */
final class LoginPolicy
{
    public function needsMagicLink(?string $verifiedAt, bool $requireEveryDevice): bool
    {
        if ($requireEveryDevice) {
            return true;
        }

        return $verifiedAt === null || $verifiedAt === '';
    }
}
