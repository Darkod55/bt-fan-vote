<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface UnitOfWork
{
    /**
     * Run the callback in one database transaction. Throw to roll it back.
     */
    public function transaction(callable $callback): mixed;
}
