<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface VoterStore
{
    public function findByEmail(string $normalized): ?Voter;

    public function findById(int $id): ?Voter;

    public function insert(string $normalized, string $original, bool $consent, string $ipHash, ?string $verifiedAt = null): Voter;

    public function markVerified(int $voterId, string $verifiedAt): void;

    /**
     * Increment votes_used only when it is still below the limit.
     * Returns the new total, or null when the voter is out of votes.
     */
    public function consumeSlot(int $voterId, int $limit): ?int;

    public function touch(int $voterId, string $ipHash): void;
}
