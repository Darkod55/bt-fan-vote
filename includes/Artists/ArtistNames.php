<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Artists;

defined('ABSPATH') || exit;

/**
 * Cleans a fan-supplied artist name and the key used to spot duplicates.
 */
final class ArtistNames
{
    public static function clean(string $name): ?string
    {
        $name = strip_tags($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? '';
        if ($name === '' || mb_strlen($name) > 100) {
            return null;
        }
        if (preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
            return null;
        }

        return $name;
    }

    public static function key(string $name): string
    {
        $clean = self::clean($name);
        if ($clean === null) {
            return '';
        }

        return mb_strtolower($clean);
    }
}
