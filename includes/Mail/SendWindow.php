<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

/**
 * Cooldown plus an hourly cap for magic-link sends.
 */
final class SendWindow
{
    public function __construct(
        private int $cooldownSeconds = 60,
        private int $maxPerHour = 5,
    ) {
        if ($this->cooldownSeconds < 0 || $this->maxPerHour < 1) {
            throw new \InvalidArgumentException('Send limits must be at least 1 per hour.');
        }
    }

    /**
     * @param list<int> $sentAt Unix timestamps.
     * @return array{allowed: bool, retry_after: int}
     */
    public function evaluate(array $sentAt, int $now): array
    {
        $recent = [];
        foreach ($sentAt as $stamp) {
            if ($stamp > $now - 3600) {
                $recent[] = $stamp;
            }
        }

        if ($recent !== []) {
            $last = max($recent);
            $since = $now - $last;
            if ($this->cooldownSeconds > 0 && $since < $this->cooldownSeconds) {
                return ['allowed' => false, 'retry_after' => $this->cooldownSeconds - $since];
            }
            if (count($recent) >= $this->maxPerHour) {
                return ['allowed' => false, 'retry_after' => max(1, (min($recent) + 3600) - $now)];
            }
        }

        return ['allowed' => true, 'retry_after' => $this->cooldownSeconds];
    }

    public function cooldown(): int
    {
        return $this->cooldownSeconds;
    }
}
