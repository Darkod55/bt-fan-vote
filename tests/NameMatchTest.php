<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Artists\ArtistNames;
use BlackTartan\FanVote\Artists\MatchThresholds;
use BlackTartan\FanVote\Artists\NameMatch;
use BlackTartan\FanVote\Voting\Artist;
use PHPUnit\Framework\TestCase;

final class NameMatchTest extends TestCase
{
    public function test_close_spellings_and_the_snuts_are_the_same_artist(): void
    {
        $artists = [
            $this->artist(1, 'Lewis Capaldi', 'published'),
            $this->artist(2, 'Paolo Nutini', 'published'),
            $this->artist(3, 'The Snuts', 'published'),
            $this->artist(4, 'Biffy Clyro', 'published'),
            $this->artist(5, 'Waiting Act', 'review'),
        ];
        $match = new NameMatch(MatchThresholds::defaults());

        $capaldi = $match->suggest('Lewis Capaldy', $artists);
        $this->assertSame('Lewis Capaldi', $capaldi[0]['name']);

        $paolo = $match->suggest('Paulo Nutini', $artists);
        $this->assertSame('Paolo Nutini', $paolo[0]['name']);

        $snuts = $match->suggest('Snuts', $artists);
        $this->assertSame(0, $snuts[0]['distance']);
        $this->assertSame('The Snuts', $snuts[0]['name']);

        $this->assertSame([], $match->suggest('Completely Different', $artists));
    }

    public function test_a_reversed_first_and_last_name_is_a_close_match(): void
    {
        $artists = [
            $this->artist(1, 'Johnny Brooks', 'published'),
            $this->artist(2, 'Lewis Capaldi', 'published'),
        ];
        $match = new NameMatch(MatchThresholds::defaults());

        $reversed = $match->suggest('Brooks Johnny', $artists);
        $this->assertSame('Johnny Brooks', $reversed[0]['name'] ?? null);

        $typo = $match->suggest('Brooks Johny', $artists);
        $this->assertSame('Johnny Brooks', $typo[0]['name'] ?? null);

        $this->assertSame([], $match->suggest('Johnny Cash', $artists));
    }

    public function test_public_suggestions_hide_names_still_in_review(): void
    {
        $artists = [
            $this->artist(5, 'Waiting Act', 'review'),
            $this->artist(4, 'Biffy Clyro', 'published'),
        ];
        $match = new NameMatch(MatchThresholds::defaults());

        $public = $match->suggest('Waiting Act', $artists, true);
        $this->assertSame([], $public);

        $private = $match->suggest('Waiting Akt', $artists, false);
        $this->assertSame('Waiting Act', $private[0]['name']);
        $this->assertSame('review', $private[0]['status']);
    }

    private function artist(int $id, string $name, string $status): Artist
    {
        return new Artist($id, $name, ArtistNames::key($name), '', $status, 'seed', null);
    }
}
