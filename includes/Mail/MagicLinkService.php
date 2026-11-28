<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

use BlackTartan\FanVote\Voting\VoterStore;

defined('ABSPATH') || exit;

/**
 * Issues and consumes magic links.
 *
 * A send that the mailer rejects is claimed immediately, so the unused token
 * cannot be replayed from a log. A second consume of the same token fails.
 */
final class MagicLinkService
{
    public function __construct(
        private LoginTokenStore $tokens,
        private VoterStore $voters,
        private SendLog $emailSends,
        private SendLog $ipSends,
        private SendWindow $emailWindow,
        private SendWindow $ipWindow,
        private LinkMailer $mailer,
        private string $linkPrefix,
        private int $ttlSeconds = 2700,
    ) {
    }

    /**
     * @return array{sent: bool, retry_after: int}
     */
    public function requestLink(int $voterId, string $to, string $returnUrl, string $ipHash, int $now, ?string $rateKey = null): array
    {
        $emailKey = hash('sha256', strtolower($rateKey ?? $to));
        $emailDecision = $this->emailWindow->evaluate($this->emailSends->timestamps($emailKey), $now);
        $ipDecision = $this->ipWindow->evaluate($this->ipSends->timestamps($ipHash), $now);
        if (!$emailDecision['allowed'] || !$ipDecision['allowed']) {
            $retry = $emailDecision['retry_after'];
            if (!$ipDecision['allowed']) {
                $retry = max($retry, $ipDecision['retry_after']);
            }

            return ['sent' => false, 'retry_after' => $retry];
        }

        $raw = MagicLinkToken::generate();
        $expires = gmdate('Y-m-d H:i:s', $now + $this->ttlSeconds);
        $this->tokens->issue(
            $voterId,
            MagicLinkToken::hash($raw),
            $returnUrl,
            $expires,
            gmdate('Y-m-d H:i:s', $now)
        );
        $url = $this->linkPrefix . rawurlencode($raw);
        $this->emailSends->record($emailKey, $now);
        $this->ipSends->record($ipHash, $now);
        if (!$this->mailer->send($to, $url)) {
            $row = $this->tokens->findByHash(MagicLinkToken::hash($raw));
            if ($row instanceof LoginToken) {
                $this->tokens->claim($row->id, gmdate('Y-m-d H:i:s', $now));
            }

            return ['sent' => false, 'retry_after' => $this->emailWindow->cooldown()];
        }

        return ['sent' => true, 'retry_after' => $this->emailWindow->cooldown()];
    }

    public function openLink(string $rawToken, int $now): ConsumeResult
    {
        $hash = MagicLinkToken::hash($rawToken);
        $row = $this->tokens->findByHash($hash);
        $stored = $row instanceof LoginToken ? $row->tokenHash : str_repeat('0', 64);
        if (!MagicLinkToken::matches($rawToken, $stored) || !$row instanceof LoginToken) {
            return ConsumeResult::invalid();
        }

        $stamp = gmdate('Y-m-d H:i:s', $now);
        if (!$this->tokens->claim($row->id, $stamp)) {
            return ConsumeResult::invalid($row->returnUrl);
        }

        $this->voters->markVerified($row->voterId, $stamp);

        return ConsumeResult::ok($row->voterId, $row->returnUrl);
    }
}
