<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\DTOs\AnimeData;
use App\DTOs\CharacterData;
use App\DTOs\VoiceActorData;
use Illuminate\Support\Facades\Http;

class AniListClient implements AnimeProvider, CharacterProvider
{
    public string $name = 'anilist';

    private const MEDIA_FIELDS = <<<'GRAPHQL'
        id
        idMal
        title { romaji english native }
        format
        episodes
        status
        averageScore
        description
        coverImage { large }
        genres
    GRAPHQL;

    public function search(string $query): ?AnimeData
    {
        $data = $this->graphql(
            <<<GRAPHQL
            query (\$search: String) {
              Page(page: 1, perPage: 1) {
                media(type: ANIME, search: \$search) {
                  {$this->mediaFields()}
                }
              }
            }
            GRAPHQL,
            ['search' => $query]
        );

        $media = $data['Page']['media'][0] ?? null;

        return $media ? $this->mapAnime($media) : null;
    }

    public function getAnimePage(int $page = 1, int $limit = 10): array
    {
        $data = $this->graphql(
            <<<GRAPHQL
            query (\$page: Int, \$perPage: Int) {
              Page(page: \$page, perPage: \$perPage) {
                media(type: ANIME, sort: ID) {
                  {$this->mediaFields()}
                }
              }
            }
            GRAPHQL,
            [
                'page' => $page,
                'perPage' => $limit,
            ]
        );

        if (! $data) {
            return [];
        }

        return array_map(
            fn (array $media) => $this->mapAnime($media),
            $data['Page']['media'] ?? []
        );
    }

    public function getCharacters(int $externalId): array
    {
        $data = $this->graphql(
            <<<'GRAPHQL'
            query ($id: Int) {
              Media(id: $id, type: ANIME) {
                characters {
                  edges {
                    role
                    node {
                      id
                      name { full native }
                      image { large }
                      description
                    }
                    voiceActors {
                      id
                      name { full }
                      languageV2
                      image { large }
                    }
                  }
                }
              }
            }
            GRAPHQL,
            ['id' => $externalId]
        );

        $edges = $data['Media']['characters']['edges'] ?? [];

        return array_map(
            fn (array $edge) => $this->mapCharacter($edge),
            $edges
        );
    }

    private function graphql(string $query, array $variables = []): ?array
    {
        $response = Http::retry(2, 200)
            ->timeout(10)
            ->asJson()
            ->post(config('services.anilist.base_url'), [
                'query' => $query,
                'variables' => $variables,
            ]);

        if (! $response->successful() || isset($response->json()['errors'])) {
            return null;
        }

        return $response->json('data');
    }

    private function mediaFields(): string
    {
        return self::MEDIA_FIELDS;
    }

    private function mapAnime(array $media): AnimeData
    {
        return new AnimeData(
            externalId: (int) $media['id'],
            malId: isset($media['idMal']) ? (int) $media['idMal'] : null,
            title: $media['title']['romaji']
                ?? $media['title']['english']
                ?? $media['title']['native']
                ?? 'Unknown',
            titleEnglish: $media['title']['english'] ?? null,
            titleJapanese: $media['title']['native'] ?? null,
            type: $media['format'] ?? null,
            episodes: $media['episodes'] ?? null,
            status: $media['status'] ?? null,
            score: isset($media['averageScore'])
                ? round(((float) $media['averageScore']) / 10, 2)
                : null,
            synopsis: isset($media['description'])
                ? strip_tags($media['description'])
                : null,
            image: $media['coverImage']['large'] ?? null,
            source: 'anilist',
            genres: $this->mapGenres($media['genres'] ?? []),
        );
    }

    private function mapGenres(array $genres): ?array
    {
        if ($genres === []) {
            return null;
        }

        return array_map(
            fn (string $name) => [
                'id' => abs(crc32('anilist|'.$name)),
                'mal_id' => null,
                'name' => $name,
            ],
            $genres
        );
    }

    private function mapCharacter(array $edge): CharacterData
    {
        $node = $edge['node'];
        $externalId = (int) $node['id'];

        return new CharacterData(
            externalId: $externalId,
            malId: null,
            name: $node['name']['full'] ?? 'Unknown',
            nameKanji: $node['name']['native'] ?? null,
            images: ! empty($node['image']['large'])
                ? [['type' => 'large', 'url' => $node['image']['large']]]
                : [],
            about: isset($node['description'])
                ? strip_tags($node['description'])
                : null,
            nicknames: [],
            role: $edge['role'] ?? null,
            voiceActors: array_map(
                fn (array $va) => $this->mapVoiceActor($va),
                $edge['voiceActors'] ?? []
            ),
            source: 'anilist',
        );
    }

    private function mapVoiceActor(array $voiceActor): VoiceActorData
    {
        $externalId = (int) $voiceActor['id'];

        return new VoiceActorData(
            externalId: $externalId,
            malId: null,
            name: $voiceActor['name']['full'] ?? 'Unknown',
            language: $voiceActor['languageV2'] ?? null,
            source: 'anilist',
            images: ! empty($voiceActor['image']['large'])
                ? [['type' => 'large', 'url' => $voiceActor['image']['large']]]
                : [],
        );
    }
}
