<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

final class Voter
{
    public function __construct(
        public readonly int $id,
        public readonly string $emailNormalized,
        public readonly string $emailOriginal,
        public int $votesUsed,
        public readonly bool $consent,
        public readonly ?string $verifiedAt,
        public string $ipHash,
    ) {
    }
}
