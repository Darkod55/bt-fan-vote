<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

use BlackTartan\FanVote\Voting\ArtistStore;
use BlackTartan\FanVote\Voting\CityBallotSource;
use BlackTartan\FanVote\Voting\Leaderboard;
use BlackTartan\FanVote\Voting\VoteStore;

defined('ABSPATH') || exit;

final class WpdbBallotSource implements CityBallotSource
{
    public function __construct(
        private ArtistStore $artists,
        private VoteStore $votes,
        private Leaderboard $leaderboard = new Leaderboard(),
    ) {
    }

    public function forCity(string $city): array
    {
        return $this->leaderboard->compose(
            $this->artists->published(),
            $this->votes->totalsForCity($city)
        );
    }
}
