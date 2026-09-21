<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\AnimeImport;

class AnimeService
{
    public function __construct(
        private AnimeProvider $provider
    ) {}

    public function search(string $query): ?AnimeData
    {
        return $this->provider->search($query);
    }

    public function importPage(
        int $page,
        int $limit = 10
    ): int {
        $animes = $this->provider->getAnimePage(
            page: $page,
            limit: config('services.anime.limit', $limit)
        );

        if (empty($animes)) {
            return -1;
        }

        // var_dump($animes);

        $importados = 0;

        foreach ($animes as $anime) {

            if (Anime::where('mal_id', $anime->malId)->exists()) {
                continue;
            }

            Anime::create(
                $anime->toArray()
            );

            $importados++;
        }

        return $importados;
    }
}
