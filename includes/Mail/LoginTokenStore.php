<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

interface LoginTokenStore
{
    public function issue(int $voterId, string $tokenHash, string $returnUrl, string $expiresAt, string $now): LoginToken;

    public function findByHash(string $tokenHash): ?LoginToken;

    /**
     * Mark one unused, unexpired token as used. False when the row lost the race.
     */
    public function claim(int $id, string $now): bool;
}
