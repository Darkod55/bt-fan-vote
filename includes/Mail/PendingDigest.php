<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Decides whether today's digest should go out. The date stamp blocks a second send.
 */
final class PendingDigest
{
    /**
     * @param list<array{name:string,votes:int,submitted:string}> $waiting
     * @return array{send:bool,lastSent:string}
     */
    public function decide(
        array $waiting,
        string $recipient,
        string $reviewUrl,
        string $siteName,
        string $lastSent,
        \DateTimeImmutable $now,
        callable $send,
    ): array {
        $today = $now->format('Y-m-d');
        if (DigestSchedule::alreadySent($lastSent, $now) || $recipient === '') {
            return ['send' => false, 'lastSent' => $lastSent];
        }
        if (!DigestMessage::shouldSend($waiting)) {
            return ['send' => false, 'lastSent' => $today];
        }

        $subject = DigestMessage::subject(count($waiting), $siteName);
        $text = DigestMessage::text($waiting, $reviewUrl, $siteName);
        $html = DigestMessage::html($waiting, $reviewUrl, $siteName);
        $sent = (bool) $send($recipient, $subject, $text, $html);

        return ['send' => $sent, 'lastSent' => $sent ? $today : $lastSent];
    }
}
