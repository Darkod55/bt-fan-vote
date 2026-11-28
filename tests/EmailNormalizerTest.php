<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Email\EmailNormalizer;
use PHPUnit\Framework\TestCase;

final class EmailNormalizerTest extends TestCase
{
    private EmailNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new EmailNormalizer();
    }

    public function test_lowercases_and_trims(): void
    {
        $this->assertSame('fan@example.com', $this->normalizer->normalize('  Fan@Example.com  '));
    }

    public function test_strips_plus_tags_for_every_domain(): void
    {
        $this->assertSame('fan@outlook.com', $this->normalizer->normalize('fan+news@outlook.com'));
        $this->assertSame('fan@outlook.com', $this->normalizer->normalize('fan+one+two@outlook.com'));
    }

    public function test_keeps_dots_for_non_gmail_domains(): void
    {
        $this->assertSame('john.doe@outlook.com', $this->normalizer->normalize('John.Doe+list@Outlook.com'));
    }

    public function test_gmail_strips_dots_and_maps_googlemail(): void
    {
        $this->assertSame('johndoe@gmail.com', $this->normalizer->normalize('J.o.h.n.Doe@gmail.com'));
        $this->assertSame('johndoe@gmail.com', $this->normalizer->normalize('john.doe@googlemail.com'));
        $this->assertSame(
            'johndoe@gmail.com',
            $this->normalizer->normalize('  John.Doe+tour@GoogleMail.com  ')
        );
    }

    public function test_rejects_addresses_that_cannot_be_split(): void
    {
        $this->assertNull($this->normalizer->normalize(''));
        $this->assertNull($this->normalizer->normalize('not-an-email'));
        $this->assertNull($this->normalizer->normalize('a@b@c.com'));
        $this->assertNull($this->normalizer->normalize('john doe@gmail.com'));
        $this->assertNull($this->normalizer->normalize('+tag@gmail.com'));
        $this->assertNull($this->normalizer->normalize('...@gmail.com'));
    }
}
