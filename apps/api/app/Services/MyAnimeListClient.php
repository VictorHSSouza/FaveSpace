<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\DTOs\AnimeData;
use App\Exceptions\AnimeProviderException;
use App\Services\Catalog\ProviderHttp;

/**
 * API oficial do MyAnimeList (v2). Só leitura pública, com o Client ID no cabeçalho.
 * Os dados saem no vocabulário do resto do código (formatos, situação e relações do AniList),
 * porque o recálculo de franquias e as telas dependem dele.
 */
class MyAnimeListClient implements AnimeProvider, CharacterProvider
{
    public string $name = 'mal';

    private const LIST_FIELDS = 'id,title,main_picture,alternative_titles,start_date,end_date,synopsis,mean,'
        .'num_list_users,nsfw,genres,media_type,status,num_episodes,start_season,studios,rating';

    private const MEDIA_TYPES = [
        'tv' => 'TV', 'ova' => 'OVA', 'movie' => 'MOVIE', 'special' => 'SPECIAL', 'tv_special' => 'SPECIAL',
        'ona' => 'ONA', 'music' => 'MUSIC', 'cm' => 'MUSIC', 'pv' => 'MUSIC',
    ];

    private const STATUSES = [
        'finished_airing' => 'FINISHED', 'currently_airing' => 'RELEASING', 'not_yet_aired' => 'NOT_YET_RELEASED',
    ];

    /** full_story aponta para a obra completa de um resumo: no AniList, a origem é PARENT. */
    private const RELATIONS = [
        'sequel' => 'SEQUEL', 'prequel' => 'PREQUEL', 'alternative_setting' => 'ALTERNATIVE',
        'alternative_version' => 'ALTERNATIVE', 'side_story' => 'SIDE_STORY', 'parent_story' => 'PARENT',
        'full_story' => 'PARENT', 'summary' => 'SUMMARY', 'spin_off' => 'SPIN_OFF', 'character' => 'CHARACTER',
        'other' => 'OTHER',
    ];

    /** @var array<int, list<array{relation_type: string, external_id: int}>> Relações que vieram junto com o anime. */
    private array $relations = [];

    public function __construct(private ProviderHttp $http) {}

    public function search(string $query): ?AnimeData
    {
        $node = $this->request('/anime', ['q' => mb_substr($query, 0, 64), 'limit' => 1, 'fields' => self::LIST_FIELDS])['data'][0]['node'] ?? null;

        return is_array($node) ? $this->mapAnime($node) : null;
    }

    public function getAnimePage(int $page = 1, int $limit = 10, ?int $year = null, ?string $status = null): array
    {
        $limit = max(1, min(100, $limit));
        $data = $this->request('/anime/ranking', [
            'ranking_type' => 'bypopularity', 'limit' => $limit, 'offset' => (max(1, $page) - 1) * $limit, 'fields' => self::LIST_FIELDS,
        ])['data'] ?? [];

        return array_values(array_map(fn (array $row) => $this->mapAnime($row['node']), array_filter($data, fn ($row) => is_array($row['node'] ?? null))));
    }

    public function getAnimeById(int $externalId): ?AnimeData
    {
        // As relações vêm na mesma chamada: getAnimeRelations logo depois não pede de novo.
        $anime = $this->request("/anime/{$externalId}", ['fields' => self::LIST_FIELDS.',related_anime']);
        if ($anime === null) {
            return null;
        }
        $this->relations = [$externalId => $this->mapRelations($anime['related_anime'] ?? [])];

        return $this->mapAnime($anime);
    }

    public function getAnimeRelations(int $externalId): array
    {
        if (isset($this->relations[$externalId])) {
            return $this->relations[$externalId];
        }

        return $this->mapRelations($this->request("/anime/{$externalId}", ['fields' => 'related_anime'])['related_anime'] ?? []);
    }

    /** @return list<array{relation_type: string, external_id: int}> */
    private function mapRelations(array $related): array
    {
        return array_values(array_filter(array_map(fn (array $edge) => isset($edge['node']['id']) ? [
            'relation_type' => self::RELATIONS[$edge['relation_type'] ?? ''] ?? 'OTHER',
            'external_id' => (int) $edge['node']['id'],
        ] : null, $related)));
    }

    /** A API oficial não oferece personagens. */
    public function getCharactersPage(int $externalId, int $page = 1): array
    {
        return ['characters' => [], 'has_next_page' => false];
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<mixed>|null
     */
    private function request(string $path, array $query): ?array
    {
        $clientId = (string) config('services.myanimelist.client_id');
        if ($clientId === '') {
            throw new AnimeProviderException('MAL_CLIENT_ID is not configured.');
        }

        return $this->http->get('myanimelist', rtrim((string) config('services.myanimelist.base_url'), '/').$path, $query, ['X-MAL-CLIENT-ID' => $clientId]);
    }

    /** @param array<string, mixed> $anime */
    public function mapAnime(array $anime): AnimeData
    {
        $id = (int) $anime['id'];
        [$startDate, $precision] = self::partialDate($anime['start_date'] ?? null);
        $picture = $anime['main_picture']['large'] ?? $anime['main_picture']['medium'] ?? null;
        $genres = array_map(fn (array $genre) => ['id' => (int) $genre['id'], 'mal_id' => (int) $genre['id'], 'name' => (string) $genre['name']], $anime['genres'] ?? []);
        $studios = array_map(fn (array $studio) => [
            'id' => (int) $studio['id'], 'name' => (string) $studio['name'], 'is_animation_studio' => true, 'url' => null, 'is_main' => true,
        ], $anime['studios'] ?? []);

        return new AnimeData(
            externalId: $id,
            malId: $id,
            title: (string) ($anime['title'] ?? 'Unknown'),
            titleEnglish: ($anime['alternative_titles']['en'] ?? '') ?: null,
            titleJapanese: ($anime['alternative_titles']['ja'] ?? '') ?: null,
            type: self::MEDIA_TYPES[$anime['media_type'] ?? ''] ?? null,
            episodes: ($anime['num_episodes'] ?? 0) ?: null,
            status: self::STATUSES[$anime['status'] ?? ''] ?? null,
            score: isset($anime['mean']) ? round((float) $anime['mean'], 2) : null,
            synopsis: ($anime['synopsis'] ?? '') ?: null,
            source: 'mal',
            popularity: isset($anime['num_list_users']) ? (int) $anime['num_list_users'] : null,
            season: isset($anime['start_season']['season']) ? strtoupper((string) $anime['start_season']['season']) : null,
            seasonYear: isset($anime['start_season']['year']) ? (int) $anime['start_season']['year'] : null,
            startDate: $startDate,
            endDate: self::partialDate($anime['end_date'] ?? null)[0],
            isAdult: ($anime['nsfw'] ?? null) === 'black' || ($anime['rating'] ?? null) === 'rx',
            genres: $genres ?: null,
            images: $picture ? [['type' => 'cover', 'url' => (string) $picture]] : null,
            studios: $studios ?: null,
            startDatePrecision: $precision,
        );
    }

    /**
     * "2017", "2017-10" ou "2017-10-07" → data completa e o quanto dela é conhecido.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function partialDate(mixed $value): array
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?$/', $value, $parts)) {
            return [null, null];
        }

        return [
            sprintf('%s-%s-%s', $parts[1], ($parts[2] ?? '') ?: '01', ($parts[3] ?? '') ?: '01'),
            match (true) {
                ! empty($parts[3]) => 'day', ! empty($parts[2]) => 'month', default => 'year'
            },
        ];
    }
}
