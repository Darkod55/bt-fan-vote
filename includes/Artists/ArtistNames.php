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

    /**
     * Comparison key: lowercase, accents and punctuation removed, a leading
     * "the" dropped, and "&" treated as "and". Exact duplicates share this key.
     */
    public static function key(string $name): string
    {
        $clean = self::clean($name);
        if ($clean === null) {
            return '';
        }

        $key = self::stripAccents($clean);
        $key = mb_strtolower($key);
        $key = str_replace('&', ' and ', $key);
        $key = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $key) ?? '';
        $key = preg_replace('/\s+/u', ' ', trim($key)) ?? '';
        $key = preg_replace('/^the /u', '', $key) ?? $key;

        return trim($key);
    }

    private static function stripAccents(string $value): string
    {
        if (function_exists('remove_accents')) {
            return remove_accents($value);
        }
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $stripped = preg_replace('/\p{Mn}/u', '', $decomposed);

                return is_string($stripped) ? $stripped : $value;
            }
        }

        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return is_string($ascii) && $ascii !== '' ? $ascii : $value;
    }
}
