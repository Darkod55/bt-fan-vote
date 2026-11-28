<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Voting;

defined('ABSPATH') || exit;

interface VoteStore
{
    public function add(int $voterId, int $artistId, string $city, string $status, bool $isNomination): void;

    /**
     * Counted votes only. Pending and expired rows stay in the audit table.
     *
     * @return array<int,int> artist id => votes
     */
    public function totalsForCity(string $city): array;
}
