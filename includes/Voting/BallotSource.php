<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface BallotSource
{
    /**
     * @return list<array{id:int,name:string,genre:string,votes:int,source:string}>
     */
    public function leaderboard(): array;
}
