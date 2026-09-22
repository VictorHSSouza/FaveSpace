<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\AnimeImport;
use App\Models\Genre;
use Illuminate\Support\Str;

class AnimeService
{
    public function __construct(
        private AnimeProvider $provider
    ) {}

    public function search(string $query): ?AnimeData
    {
        return $this->provider->search($query);
    }

    public function importPageAnime(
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
        // echo (count($animes));
        // foreach ($animes as $anime) {
        //     echo ($anime->malId . ' - ' . $anime->title . PHP_EOL);
        // }

        $importados = 0;

        foreach ($animes as $anime) {

            $animeModel = Anime::where('mal_id', $anime->malId)->first();

            if ($animeModel) {
                if ($animeModel->genres()->exists() || !$anime->genres || empty($anime->genres)) {
                    continue;
                }

                if (Genre::where('name', $anime->genres)->doesntExist()) {
                    $this->importAnimeGenres($animeModel, $anime->genres);
                }

                $importados++;
                continue;
            }

            $animeModel = Anime::create(
                $anime->toArray()
            );

            if ($anime->genres && !empty($anime->genres)) {
                $this->importAnimeGenres($animeModel, $anime->genres);
            }

            $importados++;
        }

        return $importados;
    }

    public function importAnimeGenres(Anime $anime, array $genres): void
    {
        foreach ($genres as $genre) {
            $genreModel = Genre::firstOrCreate(
                ['name' => $genre['name']],
                [
                    'mal_id' => $genre['id'],
                    'slug'   => Str::slug($genre['name']),
                ]
            );

            $anime->genres()->attach($genreModel->id);
        }
    }
}
