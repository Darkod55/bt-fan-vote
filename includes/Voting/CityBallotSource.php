<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface CityBallotSource
{
    /**
     * @return list<array{id:int,name:string,genre:string,votes:int,source:string}>
     */
    public function forCity(string $city): array;
}
