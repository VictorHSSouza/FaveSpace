<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\DTOs\AnimeData;
use App\DTOs\CharacterData;
use App\DTOs\VoiceActorData;
use App\Exceptions\AnimeProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class AniListClient implements AnimeProvider, CharacterProvider
{
    public function __construct(private ProviderRequestLimiter $limiter) {}

    public string $name = 'anilist';

    private const MEDIA_FIELDS = <<<'GRAPHQL'
        id
        idMal
        title { romaji english native }
        format
        episodes
        status
        averageScore
        popularity
        description
        season
        seasonYear
        startDate { year month day }
        endDate { year month day }
        isAdult
        coverImage { large }
        bannerImage
        genres
        studios {
          edges {
            isMain
            node {
              id
              name
              isAnimationStudio
              siteUrl
            }
          }
        }
        tags {
          id
          name
          description
          category
          rank
          isGeneralSpoiler
          isMediaSpoiler
          isAdult
        }
        staff(page: 1, perPage: 25) {
          edges {
            role
            node {
              id
              name { full }
              image { large }
            }
          }
        }
    GRAPHQL;

    public function search(string $query): ?AnimeData
    {
        try {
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
        } catch (\RuntimeException) {
            return null;
        }

        $media = $data['Page']['media'][0] ?? null;

        return $media ? $this->mapAnime($media) : null;
    }

    public function getAnimePage(
        int $page = 1,
        int $limit = 10,
        ?int $year = null,
        ?string $status = null,
    ): array {
        $perPage = min($limit, 50);

        // Status pass: catches TBA / undated titles that year windows miss.
        if ($status !== null) {
            $data = $this->graphql(
                <<<GRAPHQL
                query (\$page: Int, \$perPage: Int, \$status: MediaStatus) {
                  Page(page: \$page, perPage: \$perPage) {
                    media(type: ANIME, sort: ID, status: \$status) {
                      {$this->mediaFields()}
                    }
                  }
                }
                GRAPHQL,
                [
                    'page' => $page,
                    'perPage' => $perPage,
                    'status' => $status,
                ]
            );
        } else {
            // AniList caps page*perPage at 5000. Partition by start-date year.
            $year ??= (int) date('Y');

            $data = $this->graphql(
                <<<GRAPHQL
                query (\$page: Int, \$perPage: Int, \$greater: FuzzyDateInt, \$lesser: FuzzyDateInt) {
                  Page(page: \$page, perPage: \$perPage) {
                    media(
                      type: ANIME
                      sort: ID
                      startDate_greater: \$greater
                      startDate_lesser: \$lesser
                    ) {
                      {$this->mediaFields()}
                    }
                  }
                }
                GRAPHQL,
                [
                    'page' => $page,
                    'perPage' => $perPage,
                    'greater' => ($year * 10000) + 101,
                    'lesser' => (($year + 1) * 10000) + 101,
                ]
            );
        }

        $media = $data['Page']['media'] ?? null;
        if (! is_array($media)) {
            throw new AnimeProviderException('AniList returned an invalid media page.');
        }

        return array_map(fn (array $item) => $this->mapAnime($item), $media);
    }

    public function getAnimeById(int $externalId): ?AnimeData
    {
        $data = $this->graphql(
            <<<GRAPHQL
            query (\$id: Int) {
              Media(id: \$id, type: ANIME) {
                {$this->mediaFields()}
              }
            }
            GRAPHQL,
            ['id' => $externalId]
        );

        $media = $data['Media'] ?? null;

        return $media ? $this->mapAnime($media) : null;
    }

    public function getAnimeRelations(int $externalId): array
    {
        $data = $this->graphql(
            <<<'GRAPHQL'
            query ($id: Int) {
              Media(id: $id, type: ANIME) {
                relations {
                  edges {
                    relationType(version: 2)
                    node {
                      id
                      type
                    }
                  }
                }
              }
            }
            GRAPHQL,
            ['id' => $externalId]
        );

        $edges = $data['Media']['relations']['edges'] ?? [];
        $relations = [];

        foreach ($edges as $edge) {
            $node = $edge['node'] ?? null;
            $relationType = $edge['relationType'] ?? null;

            if (! $node || ! $relationType) {
                continue;
            }

            if (($node['type'] ?? null) !== 'ANIME') {
                continue;
            }

            $relations[] = [
                'relation_type' => (string) $relationType,
                'external_id' => (int) $node['id'],
            ];
        }

        return $relations;
    }

    public function getCharactersPage(int $externalId, int $page = 1): array
    {
        $data = $this->graphql(
            <<<'GRAPHQL'
            query ($id: Int, $page: Int) {
              Media(id: $id, type: ANIME) {
                characters(page: $page, perPage: 25) {
                  pageInfo {
                    hasNextPage
                  }
                  edges {
                    role
                    node {
                      id
                      name { full native alternative }
                      image { large }
                      description
                      gender
                      dateOfBirth { year month day }
                      age
                      bloodType
                      siteUrl
                      favourites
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
            [
                'id' => $externalId,
                'page' => $page,
            ]
        );

        $connection = $data['Media']['characters'] ?? [];

        return [
            'characters' => array_map(
                fn (array $edge) => $this->mapCharacter($edge),
                $connection['edges'] ?? []
            ),
            'has_next_page' => (bool) ($connection['pageInfo']['hasNextPage'] ?? false),
        ];
    }

    private function graphql(string $query, array $variables = []): ?array
    {
        if (app()->isProduction() && ! config('services.anilist.public_use_approved')) {
            throw new AnimeProviderException('Public use of AniList must be approved before making requests.');
        }
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->limiter->acquire('anilist');
            try {
                $response = Http::connectTimeout(3)->timeout(10)->asJson()
                    ->post(config('services.anilist.base_url'), ['query' => $query, 'variables' => $variables]);
            } catch (ConnectionException $exception) {
                if ($attempt === 1) {
                    throw $exception;
                }
                Sleep::for(200)->milliseconds();

                continue;
            }
            if ($response->status() === 429) {
                $retryAfter = max(1, (int) $response->header('Retry-After', '60'));
                $this->limiter->cooldown('anilist', $retryAfter);
                throw new AnimeProviderException('Too Many Requests. AniList rate limit reached.', $retryAfter);
            }
            if (! $response->serverError() || $attempt === 1) {
                break;
            }
            Sleep::for(200)->milliseconds();
        }

        $errors = $response->json('errors');

        if (is_array($errors) && $errors !== []) {
            throw new AnimeProviderException(
                $errors[0]['message'] ?? 'AniList GraphQL error',
                $response->status() === 429 ? max(1, (int) $response->header('Retry-After', '60')) : null,
            );
        }

        if (! $response->successful()) {
            throw new AnimeProviderException(
                'AniList HTTP '.$response->status(),
                $response->status() === 429 ? max(1, (int) $response->header('Retry-After', '60')) : null,
            );
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new AnimeProviderException('AniList returned an invalid data payload.');
        }

        return $data;
    }

    private function mediaFields(): string
    {
        return self::MEDIA_FIELDS;
    }

    private function mapAnime(array $media): AnimeData
    {
        $images = [];

        if (! empty($media['coverImage']['large'])) {
            $images[] = [
                'type' => 'cover',
                'url' => $media['coverImage']['large'],
            ];
        }

        if (! empty($media['bannerImage'])) {
            $images[] = [
                'type' => 'banner',
                'url' => $media['bannerImage'],
            ];
        }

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
            source: 'anilist',
            popularity: isset($media['popularity']) ? (int) $media['popularity'] : null,
            season: $media['season'] ?? null,
            seasonYear: isset($media['seasonYear']) ? (int) $media['seasonYear'] : null,
            startDate: $this->mapFuzzyDate($media['startDate'] ?? null),
            endDate: $this->mapFuzzyDate($media['endDate'] ?? null),
            isAdult: (bool) ($media['isAdult'] ?? false),
            genres: $this->mapGenres($media['genres'] ?? []),
            images: $images !== [] ? $images : null,
            studios: $this->mapStudios($media['studios']['edges'] ?? []),
            tags: $this->mapTags($media['tags'] ?? []),
            staff: $this->mapStaff($media['staff']['edges'] ?? []),
            startDatePrecision: $this->fuzzyPrecision($media['startDate'] ?? null),
        );
    }

    /** day, month ou year: o quanto da data o AniList conhece; nulo sem ano. */
    private function fuzzyPrecision(?array $date): ?string
    {
        return match (true) {
            $date === null || empty($date['year']) => null,
            ! empty($date['month']) && ! empty($date['day']) => 'day',
            ! empty($date['month']) => 'month',
            default => 'year',
        };
    }

    private function mapFuzzyDate(?array $date): ?string
    {
        if ($date === null || empty($date['year'])) {
            return null;
        }

        $month = str_pad((string) ($date['month'] ?? 1), 2, '0', STR_PAD_LEFT);
        $day = str_pad((string) ($date['day'] ?? 1), 2, '0', STR_PAD_LEFT);

        return sprintf('%04d-%s-%s', (int) $date['year'], $month, $day);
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

    private function mapStudios(array $edges): ?array
    {
        if ($edges === []) {
            return null;
        }

        return array_values(array_filter(array_map(
            function (array $edge) {
                $node = $edge['node'] ?? null;

                if (! $node) {
                    return null;
                }

                return [
                    'id' => (int) $node['id'],
                    'name' => $node['name'] ?? 'Unknown',
                    'is_animation_studio' => (bool) ($node['isAnimationStudio'] ?? false),
                    'url' => $node['siteUrl'] ?? null,
                    'is_main' => (bool) ($edge['isMain'] ?? false),
                ];
            },
            $edges
        )));
    }

    private function mapTags(array $tags): ?array
    {
        if ($tags === []) {
            return null;
        }

        return array_map(
            fn (array $tag) => [
                'id' => (int) $tag['id'],
                'name' => $tag['name'] ?? 'Unknown',
                'description' => $tag['description'] ?? null,
                'category' => $tag['category'] ?? null,
                'is_general_spoiler' => (bool) ($tag['isGeneralSpoiler'] ?? false),
                'is_adult' => (bool) ($tag['isAdult'] ?? false),
                'rank' => isset($tag['rank']) ? (int) $tag['rank'] : null,
                'is_media_spoiler' => (bool) ($tag['isMediaSpoiler'] ?? false),
            ],
            $tags
        );
    }

    private function mapStaff(array $edges): ?array
    {
        if ($edges === []) {
            return null;
        }

        return array_values(array_filter(array_map(
            function (array $edge) {
                $node = $edge['node'] ?? null;

                if (! $node) {
                    return null;
                }

                return [
                    'id' => (int) $node['id'],
                    'mal_id' => null,
                    'name' => $node['name']['full'] ?? 'Unknown',
                    'role' => $edge['role'] ?? null,
                    'image' => $node['image']['large'] ?? null,
                ];
            },
            $edges
        )));
    }

    private function mapCharacter(array $edge): CharacterData
    {
        $node = $edge['node'];
        $externalId = (int) $node['id'];
        $alternatives = $node['name']['alternative'] ?? [];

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
            nicknames: is_array($alternatives)
                ? array_values(array_filter($alternatives, fn ($n) => is_string($n) && $n !== ''))
                : [],
            role: $edge['role'] ?? null,
            voiceActors: array_map(
                fn (array $va) => $this->mapVoiceActor($va),
                $edge['voiceActors'] ?? []
            ),
            source: 'anilist',
            birthDate: $this->mapFuzzyDate($node['dateOfBirth'] ?? null),
            gender: $node['gender'] ?? null,
            age: $node['age'] ?? null,
            bloodType: $node['bloodType'] ?? null,
            favourites: isset($node['favourites']) ? (int) $node['favourites'] : null,
            url: $node['siteUrl'] ?? null,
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
