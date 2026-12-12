<?php

namespace App\Services\Catalog;

use InvalidArgumentException;

/**
 * O catálogo guarda um número inteiro por anime; no TMDB, um anime é um filme ou uma temporada
 * de série. O último dígito diz o tipo: filme `id×10+1`; temporada `série×1000 + temporada×10 + 2`.
 */
final class TmdbId
{
    public static function movie(int $movieId): int
    {
        return $movieId * 10 + 1;
    }

    public static function season(int $tvId, int $seasonNumber): int
    {
        if ($seasonNumber < 0 || $seasonNumber > 99) {
            throw new InvalidArgumentException('Season number out of range.');
        }

        return $tvId * 1000 + $seasonNumber * 10 + 2;
    }

    /** @return array{type: 'movie', id: int}|array{type: 'tv', id: int, season: int} */
    public static function decode(int $externalId): array
    {
        return match ($externalId % 10) {
            1 => ['type' => 'movie', 'id' => intdiv($externalId, 10)],
            2 => ['type' => 'tv', 'id' => intdiv($externalId, 1000), 'season' => intdiv($externalId % 1000, 10)],
            default => throw new InvalidArgumentException("Not a TMDB catalog id: {$externalId}"),
        };
    }
}
