<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Tests;

use BlackTartan\FanVote\Database\Schema;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    public function test_tables_keep_an_audit_trail_and_room_for_unverified_votes(): void
    {
        $sql = implode("\n", Schema::tableStatements('wp_'));

        $this->assertStringContainsString('CREATE TABLE wp_bt_fan_voters', $sql);
        $this->assertStringContainsString('email_normalized', $sql);
        $this->assertStringContainsString('email_original', $sql);
        $this->assertStringContainsString('votes_used', $sql);
        $this->assertStringContainsString('consent', $sql);
        $this->assertStringContainsString('verified_at', $sql);
        $this->assertStringContainsString('CREATE TABLE wp_bt_fan_login_tokens', $sql);
        $this->assertStringContainsString('token_hash', $sql);
        $this->assertStringContainsString('used_at', $sql);
        $this->assertStringContainsString('ip_hash', $sql);
        $this->assertStringContainsString('UNIQUE KEY email_normalized', $sql);

        $this->assertStringContainsString('CREATE TABLE wp_bt_fan_votes', $sql);
        $this->assertStringContainsString('voter_id', $sql);
        $this->assertStringContainsString('artist_id', $sql);
        $this->assertStringNotContainsString('city varchar', $sql);
        $this->assertStringContainsString('expires_at', $sql);
        $this->assertStringContainsString('is_nomination', $sql);

        $this->assertStringContainsString('CREATE TABLE wp_bt_fan_artists', $sql);
        $this->assertStringContainsString('name_key', $sql);
        $this->assertStringContainsString('nominated_by', $sql);
        $this->assertStringContainsString('page_url', $sql);
        $this->assertStringContainsString('seed_votes', $sql);
        $this->assertStringContainsString('PRIMARY KEY  (', $sql);
    }
}
