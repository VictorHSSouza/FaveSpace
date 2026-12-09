<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\DTOs\AnimeData;
use App\DTOs\CharacterData;
use App\DTOs\VoiceActorData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class JikanClient implements AnimeProvider, CharacterProvider
{
    public string $name = 'jikan_animes';

    public function search(string $query): ?AnimeData
    {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(
                    config('services.jikan.base_url').'/anime',
                    [
                        'q' => $query,
                        'limit' => 1,
                    ]
                );

            if (! $response->successful()) {
                return null;
            }

            $anime = $response->json('data.0');

            if (! $anime) {
                return null;
            }

            return $this->mapAnime($anime);

        } catch (ConnectionException) {
            return null;
        }
    }

    public function getAnimePage(
        int $page = 1,
        int $limit = 10,
        ?int $year = null,
        ?string $status = null,
    ): array {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(
                    config('services.jikan.base_url').'/anime',
                    [
                        'page' => $page,
                        'limit' => $limit,
                        'order_by' => 'mal_id',
                        'sort' => 'asc',
                    ]
                );

            if (! $response->successful()) {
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

    public function getAnimeById(int $externalId): ?AnimeData
    {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(config('services.jikan.base_url')."/anime/{$externalId}/full");

            if (! $response->successful()) {
                return null;
            }

            $anime = $response->json('data');

            return $anime ? $this->mapAnime($anime) : null;
        } catch (ConnectionException) {
            return null;
        }
    }

    public function getAnimeRelations(int $externalId): array
    {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(config('services.jikan.base_url')."/anime/{$externalId}/relations");

            if (! $response->successful()) {
                return [];
            }

            $groups = $response->json('data', []);
            $relations = [];

            foreach ($groups as $group) {
                $relationType = strtoupper(str_replace(' ', '_', (string) ($group['relation'] ?? 'OTHER')));

                foreach ($group['entry'] ?? [] as $entry) {
                    if (($entry['type'] ?? null) !== 'anime') {
                        continue;
                    }

                    $relations[] = [
                        'relation_type' => $relationType,
                        'external_id' => (int) $entry['mal_id'],
                    ];
                }
            }

            return $relations;
        } catch (ConnectionException) {
            return [];
        }
    }

    private function mapAnime(array $anime): AnimeData
    {
        $malId = (int) $anime['mal_id'];
        $coverUrl = $anime['images']['jpg']['image_url'] ?? null;
        $images = $coverUrl
            ? [['type' => 'cover', 'url' => $coverUrl]]
            : null;

        $studios = array_map(
            fn (array $studio) => [
                'id' => (int) $studio['mal_id'],
                'name' => $studio['name'] ?? 'Unknown',
                'is_animation_studio' => true,
                'url' => $studio['url'] ?? null,
                'is_main' => true,
            ],
            $anime['studios'] ?? []
        );

        return new AnimeData(
            externalId: $malId,
            malId: $malId,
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
            source: 'jikan',
            popularity: isset($anime['members']) ? (int) $anime['members'] : null,
            season: isset($anime['season']) ? strtoupper((string) $anime['season']) : null,
            seasonYear: isset($anime['year']) ? (int) $anime['year'] : null,
            startDate: isset($anime['aired']['from'])
                ? substr((string) $anime['aired']['from'], 0, 10)
                : null,
            endDate: isset($anime['aired']['to'])
                ? substr((string) $anime['aired']['to'], 0, 10)
                : null,
            isAdult: ! empty($anime['explicit_genres']),
            startDatePrecision: match (true) {
                ! isset($anime['aired']['from']) => null,
                ! empty($anime['aired']['prop']['from']['day']) => 'day',
                ! empty($anime['aired']['prop']['from']['month']) => 'month',
                default => 'year',
            },
            genres: array_map(
                fn (array $genre) => [
                    'id' => $genre['mal_id'],
                    'mal_id' => $genre['mal_id'],
                    'name' => $genre['name'],
                ],
                $anime['genres'] ?? []
            ) ?: null,
            images: $images,
            studios: $studios !== [] ? $studios : null,
            tags: null,
            staff: null,
        );
    }

    public function getCharactersPage(int $externalId, int $page = 1): array
    {
        // Jikan returns the full cast in one response; only page 1 has data.
        if ($page > 1) {
            return [
                'characters' => [],
                'has_next_page' => false,
            ];
        }

        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(
                    config('services.jikan.base_url')
                    ."/anime/{$externalId}/characters"
                );

            if (! $response->successful()) {
                return [
                    'characters' => [],
                    'has_next_page' => false,
                ];
            }

            $characters = $response->json('data', []);

            return [
                'characters' => array_map(
                    function (array $character) {
                        $characterFull = $this->getCharacterFull(
                            $character['character']['mal_id']
                        );

                        return $this->mapCharacter([
                            'mal_id' => $character['character']['mal_id'],
                            'name' => $character['character']['name'],
                            'name_kanji' => $characterFull['name_kanji'] ?? null,
                            'images' => $character['character']['images'] ?? null,
                            'about' => $characterFull['about'] ?? null,
                            'nicknames' => $characterFull['nicknames'] ?? null,
                            'url' => $characterFull['url'] ?? ($character['character']['url'] ?? null),
                            'favourites' => $characterFull['favourites'] ?? null,
                            'role' => $character['role'] ?? null,
                            'voice_actors' => array_map(
                                fn (array $va) => [
                                    'mal_id' => $va['person']['mal_id'],
                                    'name' => $va['person']['name'],
                                    'language' => $va['language'] ?? null,
                                    'images' => $va['person']['images'] ?? null,
                                ],
                                $character['voice_actors'] ?? []
                            ),
                        ]);
                    },
                    $characters
                ),
                'has_next_page' => false,
            ];
        } catch (ConnectionException) {
            return [
                'characters' => [],
                'has_next_page' => false,
            ];
        }
    }

    public function getCharacterFull(int $malId): ?array
    {
        try {
            $response = Http::retry(2, 200)
                ->timeout(5)
                ->get(
                    config('services.jikan.base_url')."/characters/{$malId}/full"
                );

            if (! $response->successful()) {
                return null;
            }

            $character = $response->json('data');

            if (! $character) {
                return null;
            }

            return [
                'mal_id' => $character['mal_id'],
                'name' => $character['name'],
                'name_kanji' => $character['name_kanji'] ?? null,
                'images' => $character['images'] ?? null,
                'about' => $character['about'] ?? null,
                'nicknames' => $character['nicknames'] ?? null,
                'url' => $character['url'] ?? null,
                'favourites' => isset($character['favorites'])
                    ? (int) $character['favorites']
                    : null,
            ];

        } catch (ConnectionException) {
            return null;
        }
    }

    private function mapCharacter(array $character): CharacterData
    {
        $malId = (int) $character['mal_id'];

        return new CharacterData(
            externalId: $malId,
            malId: $malId,
            name: $character['name'],
            nameKanji: $character['name_kanji'] ?? null,
            images: $this->mapCharacterImages(
                $character['images'] ?? null
            ),
            about: $character['about'] ?? null,
            nicknames: $this->mapCharacterNicknames($character['nicknames'] ?? []),
            role: $character['role'] ?? null,
            voiceActors: $this->mapVoiceActors($character['voice_actors'] ?? []),
            source: 'jikan',
            birthDate: null,
            gender: null,
            age: null,
            bloodType: null,
            favourites: isset($character['favourites'])
                ? (int) $character['favourites']
                : null,
            url: $character['url'] ?? null,
        );
    }

    private function mapCharacterImages(?array $images): array
    {
        if (! $images) {
            return [];
        }

        $result = [];

        foreach ($images as $type => $image) {
            if (! empty($image['image_url'])) {
                $result[] = [
                    'type' => $type,
                    'url' => $image['image_url'],
                ];
            }

            if (! empty($image['small_image_url'])) {
                $result[] = [
                    'type' => 'small',
                    'url' => $image['small_image_url'],
                ];
            }
        }

        return $result;
    }

    private function mapVoiceActors(array $voiceActors): array
    {
        return array_map(
            function (array $voiceActor) {
                $malId = (int) $voiceActor['mal_id'];

                return new VoiceActorData(
                    externalId: $malId,
                    malId: $malId,
                    name: $voiceActor['name'],
                    language: $voiceActor['language'] ?? null,
                    source: 'jikan',
                    images: $this->mapVoiceActorImages($voiceActor['images'] ?? null),
                );
            },
            $voiceActors
        );
    }

    private function mapVoiceActorImages(?array $images): array
    {
        if (! $images) {
            return [];
        }

        $result = [];

        foreach ($images as $type => $image) {
            if (! empty($image['image_url'])) {
                $result[] = [
                    'type' => $type,
                    'url' => $image['image_url'],
                ];
            }

            if (! empty($image['small_image_url'])) {
                $result[] = [
                    'type' => 'small',
                    'url' => $image['small_image_url'],
                ];
            }
        }

        return $result;
    }

    private function mapCharacterNicknames(?array $nicknames): array
    {
        if (! $nicknames) {
            return [];
        }

        $result = [];

        foreach ($nicknames as $nickname) {
            if (! empty($nickname)) {
                $result[] = $nickname;
            }
        }

        return $result;
    }
}
