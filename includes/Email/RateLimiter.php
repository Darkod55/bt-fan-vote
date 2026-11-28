<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

interface RateLimiter
{
    /**
     * Record one attempt and report whether it is still under the limit.
     */
    public function allow(string $bucket): bool;
}
