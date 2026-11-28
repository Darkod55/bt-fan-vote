<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Frontend;

defined('ABSPATH') || exit;

/**
 * Share sentence for one voter's public picks.
 *
 * %1$s is the natural-language list of artist names. %2$s is the page URL.
 * Hidden artists are left out. The same join is mirrored in assets/js/fan-vote.js.
 */
final class ShareText
{
    public const DEFAULT_TEMPLATE = "I voted for %1\$s in Black Tartan's You Pick The Lineup. Pick yours: %2\$s";

    /**
     * @param list<array{name?:string,hidden?:bool,review?:bool}> $rows
     * @return list<string>
     */
    public function names(array $rows): array
    {
        $names = [];
        foreach ($rows as $row) {
            if (!empty($row['hidden']) || !empty($row['review'])) {
                continue;
            }
            if (array_key_exists('votes', $row) && (int) $row['votes'] === 0) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $names[] = $name;
        }

        return $names;
    }

    /**
     * @param list<string> $names
     */
    public function join(array $names): string
    {
        $clean = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name !== '') {
                $clean[] = $name;
            }
        }

        $count = count($clean);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $clean[0];
        }
        if ($count === 2) {
            return $clean[0] . ' and ' . $clean[1];
        }

        $last = array_pop($clean);

        return implode(', ', $clean) . ' and ' . $last;
    }

    /**
     * @param list<array{name?:string,hidden?:bool,review?:bool}> $rows
     */
    public function compose(string $template, array $rows, string $url): string
    {
        $joined = $this->join($this->names($rows));
        if ($joined === '' || $template === '') {
            return '';
        }

        return strtr($template, [
            '%1$s' => $joined,
            '%2$s' => $url,
        ]);
    }
}
