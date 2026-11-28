<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Frontend\ShareText;
use PHPUnit\Framework\TestCase;

final class ShareTextTest extends TestCase
{
    public function test_example_sentence_skips_hidden_artists_and_uses_a_natural_list(): void
    {
        $text = (new ShareText())->compose(
            ShareText::DEFAULT_TEMPLATE,
            [
                ['name' => 'Calvin Harris', 'hidden' => false],
                ['name' => 'Secret Act', 'hidden' => true],
                ['name' => 'Waiting Act', 'hidden' => false, 'review' => true],
                ['name' => '  ', 'hidden' => false],
                ['name' => 'Lewis Capaldi', 'hidden' => false],
                ['name' => 'Biffy Clyro', 'hidden' => false],
            ],
            'https://blacktartan.example/lineup'
        );

        $this->assertSame(
            "I voted for Calvin Harris, Lewis Capaldi and Biffy Clyro in Black Tartan's You Pick The Lineup. Pick yours: https://blacktartan.example/lineup",
            $text
        );
    }

    public function test_one_and_two_names_do_not_take_a_comma(): void
    {
        $share = new ShareText();

        $this->assertSame('Paolo Nutini', $share->join(['Paolo Nutini']));
        $this->assertSame('Paolo Nutini and Biffy Clyro', $share->join(['Paolo Nutini', 'Biffy Clyro']));
    }

    public function test_hidden_only_ballots_produce_no_share_text(): void
    {
        $text = (new ShareText())->compose(
            ShareText::DEFAULT_TEMPLATE,
            [
                ['name' => 'Secret Act', 'hidden' => true],
            ],
            'https://blacktartan.example/lineup'
        );

        $this->assertSame('', $text);
    }

    public function test_template_placeholders_are_replaced_without_sprintf(): void
    {
        $text = (new ShareText())->compose(
            'Picks: %1$s. Link: %2$s. A literal 100% stays.',
            [
                ['name' => 'The Snuts', 'hidden' => false],
            ],
            'https://blacktartan.example/lineup'
        );

        $this->assertSame(
            'Picks: The Snuts. Link: https://blacktartan.example/lineup. A literal 100% stays.',
            $text
        );
    }
}
