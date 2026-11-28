<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Session;

use BlackTartan\FanVote\Email\EmailNormalizer;
use BlackTartan\FanVote\Email\EmailValidator;
use BlackTartan\FanVote\Email\ValidationContext;
use BlackTartan\FanVote\Voting\DuplicateVoterException;
use BlackTartan\FanVote\Voting\Voter;
use BlackTartan\FanVote\Voting\VoterStore;

defined('ABSPATH') || exit;

/**
 * Opens a voter session.
 *
 * Address quality is checked before the per-IP rate limit, and the rate limit
 * runs only when the email is new and consent has been given. A returning
 * normalised address skips both, so "j.doe+x@gmail.com" finds "jdoe@gmail.com".
 */
final class SessionService
{
    private EmailNormalizer $normalizer;

    public function __construct(
        private EmailValidator $validator,
        private VoterStore $voters,
        private int $limit = 10,
        ?EmailNormalizer $normalizer = null,
    ) {
        if ($this->limit < 1) {
            throw new \InvalidArgumentException('Vote limit must be at least 1.');
        }
        $this->normalizer = $normalizer ?? new EmailNormalizer();
    }

    public function start(string $raw, bool $consent, string $ipHash): SessionResult
    {
        $trimmed = trim($raw);
        $probe = $this->normalizer->normalize($trimmed);
        $existing = $probe !== null ? $this->voters->findByEmail($probe) : null;
        if ($existing instanceof Voter) {
            $this->voters->touch($existing->id, $ipHash);
            $existing = $this->voters->findById($existing->id) ?? $existing;

            return SessionResult::existing($existing, $this->remaining($existing));
        }

        $quality = $this->validator->validate($trimmed, new ValidationContext($ipHash, false));
        if (!$quality->ok) {
            return SessionResult::fail($quality->code, $quality->message);
        }
        if (!$consent) {
            return SessionResult::fail('consent_required', 'Consent is required before you can vote.');
        }

        $gated = $this->validator->validate($trimmed, new ValidationContext($ipHash, true));
        if (!$gated->ok) {
            return SessionResult::fail($gated->code, $gated->message);
        }

        try {
            $voter = $this->voters->insert($gated->normalized, $trimmed, true, $ipHash);
        } catch (DuplicateVoterException) {
            $voter = $this->voters->findByEmail($gated->normalized);
            if (!$voter instanceof Voter) {
                return SessionResult::fail('unavailable', 'That email could not be saved. Try again.');
            }

            return SessionResult::existing($voter, $this->remaining($voter));
        }

        return SessionResult::created($voter, $this->limit);
    }

    private function remaining(Voter $voter): int
    {
        return max(0, $this->limit - $voter->votesUsed);
    }
}
