<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

interface SendLog
{
    /**
     * @return list<int>
     */
    public function timestamps(string $bucket): array;

    public function record(string $bucket, int $now): void;
}
