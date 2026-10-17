<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\DTOs\AnimeData;
use App\Models\Anime;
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
        int $limit = 10,
        ?int $year = null,
    ): int {
        $animes = $this->provider->getAnimePage(
            page: $page,
            limit: config('services.anime.limit', $limit),
            year: $year,
        );

        if (empty($animes)) {
            return -1;
        }

        $importados = 0;

        foreach ($animes as $anime) {
            $animeModel = Anime::where('source', $anime->source)
                ->where('external_id', $anime->externalId)
                ->first();

            if ($animeModel) {
                if ($animeModel->genres()->exists() || ! $anime->genres || empty($anime->genres)) {
                    continue;
                }

                $this->importAnimeGenres($animeModel, $anime->genres, $anime->source);
                $importados++;
                continue;
            }

            $payload = $anime->toArray();
            unset($payload['genres']);

            $animeModel = Anime::create($payload);

            if ($anime->genres && ! empty($anime->genres)) {
                $this->importAnimeGenres($animeModel, $anime->genres, $anime->source);
            }

            $importados++;
        }

        return $importados;
    }

    public function importAnimeGenres(Anime $anime, array $genres, string $source): void
    {
        foreach ($genres as $genre) {
            $externalId = (int) ($genre['id'] ?? crc32($source.'|'.$genre['name']));
            $malId = isset($genre['mal_id']) ? (int) $genre['mal_id'] : null;

            $genreModel = Genre::firstOrCreate(
                [
                    'source' => $source,
                    'external_id' => $externalId,
                ],
                [
                    'mal_id' => $malId,
                    'name' => $genre['name'],
                    'slug' => Str::slug($genre['name']),
                ]
            );

            $anime->genres()->syncWithoutDetaching([$genreModel->id]);
        }
    }
}
