<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Database;

defined('ABSPATH') || exit;

/**
 * dbDelta-ready CREATE TABLE statements.
 *
 * verified_at is set when a magic link is used. Votes require that timestamp.
 * Vote rows default to status "counted".
 * Set status to "pending" (and optionally expires_at) to keep unconfirmed
 * ballots in the audit table without showing them on the leaderboard.
 */
final class Schema
{
    /**
     * @return list<string>
     */
    public static function tableStatements(string $prefix): array
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw new \InvalidArgumentException('Unsafe table prefix.');
        }

        $voters = $prefix . 'bt_fan_voters';
        $votes = $prefix . 'bt_fan_votes';
        $artists = $prefix . 'bt_fan_artists';

        return [
            "CREATE TABLE {$voters} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email_normalized varchar(190) NOT NULL,
  email_original varchar(190) NOT NULL,
  votes_used smallint(5) unsigned NOT NULL DEFAULT 0,
  consent tinyint(1) NOT NULL DEFAULT 0,
  verified_at datetime NULL DEFAULT NULL,
  ip_hash char(64) NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email_normalized (email_normalized),
  KEY ip_hash (ip_hash)
)",
            "CREATE TABLE {$votes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  voter_id bigint(20) unsigned NOT NULL,
  artist_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'counted',
  is_nomination tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  expires_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY voter_id (voter_id),
  KEY artist_id (artist_id),
  KEY status (status)
)",
            "CREATE TABLE {$artists} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  name_key varchar(100) NOT NULL,
  genre varchar(100) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'published',
  source varchar(20) NOT NULL DEFAULT 'seed',
  nominated_by bigint(20) unsigned NULL DEFAULT NULL,
  page_url varchar(500) NOT NULL DEFAULT '',
  seed_votes smallint(5) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY name_key (name_key),
  KEY status (status)
)",
            "CREATE TABLE {$prefix}bt_fan_login_tokens (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  voter_id bigint(20) unsigned NOT NULL,
  token_hash char(64) NOT NULL,
  return_url varchar(500) NOT NULL,
  expires_at datetime NOT NULL,
  used_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY voter_id (voter_id)
)",
        ];
    }
}
