<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Artists\ArtistNames;
use PHPUnit\Framework\TestCase;

final class ArtistNamesTest extends TestCase
{
    public function test_the_key_folds_case_punctuation_the_and_ampersand(): void
    {
        $this->assertSame('biffy clyro', ArtistNames::key('Biffy Clyro'));
        $this->assertSame('biffy clyro', ArtistNames::key('  biffy   CLYRO! '));
        $this->assertSame('snuts', ArtistNames::key('The Snuts'));
        $this->assertSame('snuts', ArtistNames::key('Snuts'));
        $this->assertSame(ArtistNames::key('Mumford & Sons'), ArtistNames::key('Mumford and Sons'));
    }

    public function test_accents_do_not_make_a_different_key(): void
    {
        $this->assertSame(ArtistNames::key('Jose Gonzalez'), ArtistNames::key('José González'));
    }
}
