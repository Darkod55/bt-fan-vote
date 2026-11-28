<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\ArtistStore;
use BlackTartan\FanVote\Voting\BallotSource;
use BlackTartan\FanVote\Voting\Leaderboard;
use BlackTartan\FanVote\Voting\VoteStore;

defined('ABSPATH') || exit;

final class WpdbBallotSource implements BallotSource
{
    public function __construct(
        private ArtistStore $artists,
        private VoteStore $votes,
        private Leaderboard $leaderboard = new Leaderboard(),
    ) {
    }

    public function leaderboard(): array
    {
        return $this->leaderboard->compose(
            $this->artists->published(),
            $this->votes->totals()
        );
    }
}
