<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Artists;

defined('ABSPATH') || exit;

/**
 * The six artists from the "You Pick The Lineup" demo.
 *
 * Seed rows start at zero votes. The demo's per-city numbers lived only in
 * the browser and are not copied in, so the public board is real votes only.
 */
final class Catalog
{
    /**
     * @return list<array{name:string,genre:string}>
     */
    public static function definitions(): array
    {
        return [
            ['name' => 'Biffy Clyro', 'genre' => 'Rock'],
            ['name' => 'Lewis Capaldi', 'genre' => 'Pop'],
            ['name' => 'Paolo Nutini', 'genre' => 'Soul / Indie'],
            ['name' => 'Calvin Harris', 'genre' => 'Dance'],
            ['name' => 'The Snuts', 'genre' => 'Indie Rock'],
            ['name' => 'Amy Macdonald', 'genre' => 'Pop / Folk'],
        ];
    }
}
