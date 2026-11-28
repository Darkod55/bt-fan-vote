<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Mail\ApprovalMessage;
use PHPUnit\Framework\TestCase;

final class ApprovalMessageTest extends TestCase
{
    public function test_the_plain_message_names_the_artist_and_links_to_the_page(): void
    {
        $text = ApprovalMessage::text(
            'Wet Leg',
            'https://blacktartan.example/lineup',
            'Black Tartan'
        );

        $this->assertStringContainsString('Wet Leg', $text);
        $this->assertStringContainsString('https://blacktartan.example/lineup', $text);
        $this->assertStringContainsString("Black Tartan's You Pick The Lineup", $text);
    }

    public function test_the_html_message_escapes_the_name_and_uses_the_page_as_the_link(): void
    {
        $html = ApprovalMessage::html(
            'A & B <band>',
            'https://blacktartan.example/lineup?x=1',
            'Black Tartan'
        );

        $this->assertStringContainsString('A &amp; B &lt;band&gt;', $html);
        $this->assertStringContainsString('href="https://blacktartan.example/lineup?x=1"', $html);
        $this->assertStringNotContainsString('A & B <band>', $html);
    }
}
