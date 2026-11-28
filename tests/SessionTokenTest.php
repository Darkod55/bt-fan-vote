<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Session\SessionToken;
use PHPUnit\Framework\TestCase;

final class SessionTokenTest extends TestCase
{
    public function test_round_trips_a_voter_id_until_expiry(): void
    {
        $tokens = new SessionToken('test-key');
        $token = $tokens->issue(42, 2_000);

        $claims = $tokens->parse($token, 1_999);

        $this->assertNotNull($claims);
        $this->assertSame(42, $claims->voterId);
        $this->assertSame(2_000, $claims->expiresAt);
        $this->assertNull($tokens->parse($token, 2_000));
    }

    public function test_rejects_tampering_garbage_and_the_wrong_key(): void
    {
        $tokens = new SessionToken('test-key');
        $token = $tokens->issue(7, 5_000);
        [$payload, $signature] = explode('.', $token, 2);

        $this->assertNull($tokens->parse($payload . 'x.' . $signature, 1));
        $this->assertNull($tokens->parse($payload . '.' . $signature . 'x', 1));
        $this->assertNull($tokens->parse('not-a-token', 1));
        $this->assertNull($tokens->parse('', 1));
        $this->assertNull((new SessionToken('other-key'))->parse($token, 1));
    }
}
