<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\DTOs\AnimeData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class JikanClient implements AnimeProvider
{
    public string $name = 'jikan_animes';

    public function search(string $query): ?AnimeData
    {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(
                    config('services.jikan.base_url') . '/anime',
                    [
                        'q' => $query,
                        'limit' => 1,
                    ]
                );

            if (!$response->successful()) {
                return null;
            }

            $anime = $response->json('data.0');

            if (!$anime) {
                return null;
            }

            return $this->mapAnime($anime);

        } catch (ConnectionException) {
            return null;
        }
    }

    public function getAnimePage(
        int $page = 1,
        int $limit = 10
    ): array {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(
                    config('services.jikan.base_url') . '/anime',
                    [
                        'page' => $page,
                        'limit' => $limit,
                        'order_by' => 'mal_id',
                        'sort' => 'asc',
                    ]
                );

            if (!$response->successful()) {
                return [];
            }

            $animes = $response->json('data', []);

            return array_map(
                fn (array $anime) => $this->mapAnime($anime),
                $animes
            );

        } catch (ConnectionException) {
            return [];
        }
    }

    private function mapAnime(array $anime): AnimeData
    {
        return new AnimeData(
            malId: $anime['mal_id'],
            title: $anime['title'],
            titleEnglish: $anime['title_english'] ?? null,
            titleJapanese: $anime['title_japanese'] ?? null,
            type: $anime['type'] ?? null,
            episodes: $anime['episodes'] ?? null,
            status: $anime['status'] ?? null,
            score: isset($anime['score'])
                ? (float) $anime['score']
                : null,
            synopsis: $anime['synopsis'] ?? null,
            image: $anime['images']['jpg']['image_url'] ?? null,
            source: 'jikan',
            genres: array_map(
                fn (array $genre) => [
                    'id' => $genre['mal_id'],
                    'name' => $genre['name'],
                ],
                $anime['genres'] ?? []
            ) ?: null
        );
    }
}
