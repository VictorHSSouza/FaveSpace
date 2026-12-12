<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\DTOs\AnimeData;
use App\Exceptions\AnimeProviderException;
use App\Services\Catalog\ProviderHttp;
use App\Services\Catalog\TmdbId;
use App\Services\Catalog\WikidataClient;
use Illuminate\Support\Carbon;

/**
 * TMDB com o Wikidata. Cada temporada de série e cada filme japonês de animação vira um anime;
 * os IDs seguem {@see TmdbId}. Título e sinopse em português quando o TMDB tem a tradução.
 * Os termos do TMDB limitam o cache a 6 meses: `catalog:refresh` renova os dados antes disso.
 */
class TmdbClient implements AnimeProvider, CharacterProvider
{
    public string $name = 'tmdb';

    private const ANIMATION_GENRE = 16;

    public function __construct(private ProviderHttp $http, private WikidataClient $wikidata) {}

    public function search(string $query): ?AnimeData
    {
        $show = $this->request('/search/tv', ['query' => mb_substr($query, 0, 100)])['results'][0] ?? null;
        if (is_array($show)) {
            return $this->getAnimeById(TmdbId::season((int) $show['id'], 1));
        }
        $movie = $this->request('/search/movie', ['query' => mb_substr($query, 0, 100)])['results'][0] ?? null;

        return is_array($movie) ? $this->getAnimeById(TmdbId::movie((int) $movie['id'])) : null;
    }

    /** Uma página de séries e uma de filmes japoneses de animação, das mais populares às menos. */
    public function getAnimePage(int $page = 1, int $limit = 10, ?int $year = null, ?string $status = null): array
    {
        $filters = ['with_genres' => self::ANIMATION_GENRE, 'with_original_language' => 'ja', 'sort_by' => 'popularity.desc', 'include_adult' => 'false', 'page' => max(1, $page)];
        $animes = [];
        foreach ($this->request('/discover/tv', $filters)['results'] ?? [] as $row) {
            $show = $this->show((int) $row['id']);
            foreach ($show['seasons'] ?? [] as $season) {
                $animes[] = $this->mapSeason($show, $this->season((int) $row['id'], (int) $season['season_number']) ?? $season);
            }
        }
        foreach ($this->request('/discover/movie', $filters)['results'] ?? [] as $row) {
            $movie = $this->movie((int) $row['id']);
            if ($movie !== null) {
                $animes[] = $this->mapMovie($movie);
            }
        }

        return $animes;
    }

    public function getAnimeById(int $externalId): ?AnimeData
    {
        $id = TmdbId::decode($externalId);
        if ($id['type'] === 'movie') {
            $movie = $this->movie($id['id']);

            return $movie === null ? null : $this->mapMovie($movie);
        }
        $show = $this->show($id['id']);
        $season = $this->season($id['id'], $id['season']);

        return $show === null || $season === null ? null : $this->mapSeason($show, $season);
    }

    /**
     * Temporadas em sequência; especiais (temporada 0) como história paralela da primeira;
     * filmes ligados à série pelo Wikidata e uns aos outros pela coleção do TMDB.
     */
    public function getAnimeRelations(int $externalId): array
    {
        $id = TmdbId::decode($externalId);
        $relations = [];
        $add = function (string $type, int $target) use (&$relations, $externalId): void {
            if ($target !== $externalId) {
                $relations[] = ['relation_type' => $type, 'external_id' => $target];
            }
        };

        if ($id['type'] === 'tv') {
            $show = $this->show($id['id']) ?? [];
            $numbers = array_map(fn (array $season) => (int) $season['season_number'], $show['seasons'] ?? []);
            $regular = array_values(array_filter($numbers, fn (int $number) => $number > 0));
            sort($regular);
            $position = array_search($id['season'], $regular, true);
            if ($id['season'] === 0 && $regular !== []) {
                $add('PARENT', TmdbId::season($id['id'], $regular[0]));
            }
            if ($position !== false) {
                if ($position > 0) {
                    $add('PREQUEL', TmdbId::season($id['id'], $regular[$position - 1]));
                }
                if (isset($regular[$position + 1])) {
                    $add('SEQUEL', TmdbId::season($id['id'], $regular[$position + 1]));
                }
                $sequence = $position === 0 || ! isset($regular[$position + 1]) ? $this->wikidata->seriesSequence($id['id']) : [];
                if ($position === 0 && ($sequence['follows'] ?? null) !== null) {
                    $previous = array_filter(array_map(fn (array $season) => (int) $season['season_number'], $this->show($sequence['follows'])['seasons'] ?? []), fn (int $number) => $number > 0);
                    if ($previous !== []) {
                        $add('PREQUEL', TmdbId::season($sequence['follows'], max($previous)));
                    }
                }
                if (! isset($regular[$position + 1]) && ($sequence['followed_by'] ?? null) !== null) {
                    $add('SEQUEL', TmdbId::season($sequence['followed_by'], 1));
                }
                if ($position === 0) {
                    if (in_array(0, $numbers, true)) {
                        $add('SIDE_STORY', TmdbId::season($id['id'], 0));
                    }
                    foreach ($this->wikidata->moviesOfSeries($id['id']) as $movieId) {
                        $add('SIDE_STORY', TmdbId::movie($movieId));
                    }
                }
            }

            return $relations;
        }

        $movie = $this->movie($id['id']) ?? [];
        $tvId = $this->wikidata->seriesOfMovie($id['id']);
        if ($tvId !== null) {
            $add('PARENT', TmdbId::season($tvId, 1));
        }
        $collectionId = $movie['belongs_to_collection']['id'] ?? null;
        if ($collectionId !== null) {
            $parts = $this->request("/collection/{$collectionId}", ['language' => 'en-US'])['parts'] ?? [];
            usort($parts, fn (array $a, array $b) => [(string) ($a['release_date'] ?? '9999'), (int) $a['id']] <=> [(string) ($b['release_date'] ?? '9999'), (int) $b['id']]);
            $ids = array_map(fn (array $part) => (int) $part['id'], $parts);
            $position = array_search($id['id'], $ids, true);
            if ($position !== false && $position > 0) {
                $add('PREQUEL', TmdbId::movie($ids[$position - 1]));
            }
            if ($position !== false && isset($ids[$position + 1])) {
                $add('SEQUEL', TmdbId::movie($ids[$position + 1]));
            }
        }

        return $relations;
    }

    /** Os personagens do TMDB não têm ID próprio; ficam fora nesta fonte. */
    public function getCharactersPage(int $externalId, int $page = 1): array
    {
        return ['characters' => [], 'has_next_page' => false];
    }

    /**
     * Resultados de busca por título (séries ou filmes), para o pareamento.
     *
     * @param  'tv'|'movie'  $kind
     * @return list<array<string, mixed>>
     */
    public function searchResults(string $kind, string $query): array
    {
        return array_values($this->request("/search/{$kind}", ['query' => mb_substr($query, 0, 100), 'language' => 'en-US'])['results'] ?? []);
    }

    /** @return array<string, mixed>|null */
    public function show(int $tvId): ?array
    {
        return $this->request("/tv/{$tvId}", ['language' => 'en-US', 'append_to_response' => 'translations,keywords']);
    }

    /** @return array<string, mixed>|null */
    public function season(int $tvId, int $number): ?array
    {
        return $this->request("/tv/{$tvId}/season/{$number}", ['language' => 'en-US', 'append_to_response' => 'translations']);
    }

    /** @return array<string, mixed>|null */
    public function movie(int $movieId): ?array
    {
        return $this->request("/movie/{$movieId}", ['language' => 'en-US', 'append_to_response' => 'translations,keywords']);
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<mixed>|null
     */
    private function request(string $path, array $query): ?array
    {
        $token = (string) config('services.tmdb.token');
        if ($token === '') {
            throw new AnimeProviderException('TMDB_TOKEN is not configured.');
        }

        return $this->http->get('tmdb', rtrim((string) config('services.tmdb.base_url'), '/').$path, $query, ['Authorization' => 'Bearer '.$token]);
    }

    /**
     * @param  array<string, mixed>  $show
     * @param  array<string, mixed>  $season
     */
    public function mapSeason(array $show, array $season): AnimeData
    {
        $tvId = (int) $show['id'];
        $number = (int) $season['season_number'];
        $showPt = self::portuguese($show['translations']['translations'] ?? []);
        $seasonPt = self::portuguese($season['translations']['translations'] ?? []);
        $showName = (string) ($show['name'] ?? $show['original_name'] ?? 'Unknown');
        $suffix = self::seasonSuffix((string) ($season['name'] ?? ''), $number);
        $suffixPt = self::seasonSuffix((string) ($seasonPt['name'] ?? ''), $number, 'Temporada');
        $airDates = array_values(array_filter(array_map(fn (array $episode) => $episode['air_date'] ?? null, $season['episodes'] ?? [])));
        $start = ($season['air_date'] ?? null) ?: ($airDates[0] ?? null);
        $nextSeason = $show['next_episode_to_air']['season_number'] ?? null;
        $status = match (true) {
            $start === null || Carbon::parse($start)->isFuture() => 'NOT_YET_RELEASED',
            $nextSeason !== null && (int) $nextSeason === $number => 'RELEASING',
            ($show['status'] ?? null) === 'Canceled' && $number === max(array_map(fn ($s) => (int) $s['season_number'], $show['seasons'] ?? [$season])) => 'CANCELLED',
            default => 'FINISHED',
        };
        $title = self::seasonTitle($showName, $suffix);
        $titlePt = ($showPt['name'] ?? '') !== '' ? self::seasonTitle($showPt['name'], $suffixPt) : null;

        return new AnimeData(
            externalId: TmdbId::season($tvId, $number),
            malId: null,
            title: $titlePt ?? $title,
            titleEnglish: $title,
            titleJapanese: ($show['original_language'] ?? null) === 'ja' ? ($show['original_name'] ?? null) : null,
            type: $number === 0 ? 'SPECIAL' : 'TV',
            episodes: ($season['episode_count'] ?? count($season['episodes'] ?? [])) ?: null,
            status: $status,
            score: ($season['vote_average'] ?? 0) > 0 ? round((float) $season['vote_average'], 2) : (($show['vote_average'] ?? 0) > 0 ? round((float) $show['vote_average'], 2) : null),
            synopsis: (($season['overview'] ?? '') ?: ($number <= 1 ? ($show['overview'] ?? '') : '')) ?: null,
            source: 'tmdb',
            popularity: isset($show['vote_count']) ? (int) $show['vote_count'] : null,
            season: self::seasonOf($start)[0],
            seasonYear: self::seasonOf($start)[1],
            startDate: $start,
            endDate: $status === 'FINISHED' ? (end($airDates) ?: null) : null,
            isAdult: (bool) ($show['adult'] ?? false),
            genres: self::genres($show['genres'] ?? []),
            images: self::images($season['poster_path'] ?? $show['poster_path'] ?? null, $show['backdrop_path'] ?? null),
            studios: self::studios($show['production_companies'] ?? []),
            tags: self::tags($show['keywords']['results'] ?? []),
            startDatePrecision: $start ? 'day' : null,
            synopsisPtBr: (($seasonPt['overview'] ?? '') ?: ($number <= 1 ? ($showPt['overview'] ?? '') : '')) ?: null,
        );
    }

    /** @param array<string, mixed> $movie */
    public function mapMovie(array $movie): AnimeData
    {
        $pt = self::portuguese($movie['translations']['translations'] ?? []);
        $start = ($movie['release_date'] ?? '') ?: null;
        $title = (string) ($movie['title'] ?? $movie['original_title'] ?? 'Unknown');

        return new AnimeData(
            externalId: TmdbId::movie((int) $movie['id']),
            malId: null,
            title: (($pt['title'] ?? '') ?: null) ?? $title,
            titleEnglish: $title,
            titleJapanese: ($movie['original_language'] ?? null) === 'ja' ? ($movie['original_title'] ?? null) : null,
            type: 'MOVIE',
            episodes: 1,
            status: $start === null || Carbon::parse($start)->isFuture() ? 'NOT_YET_RELEASED' : 'FINISHED',
            score: ($movie['vote_average'] ?? 0) > 0 ? round((float) $movie['vote_average'], 2) : null,
            synopsis: ($movie['overview'] ?? '') ?: null,
            source: 'tmdb',
            popularity: isset($movie['vote_count']) ? (int) $movie['vote_count'] : null,
            season: self::seasonOf($start)[0],
            seasonYear: self::seasonOf($start)[1],
            startDate: $start,
            endDate: $start,
            isAdult: (bool) ($movie['adult'] ?? false),
            genres: self::genres($movie['genres'] ?? []),
            images: self::images($movie['poster_path'] ?? null, $movie['backdrop_path'] ?? null),
            studios: self::studios($movie['production_companies'] ?? []),
            tags: self::tags($movie['keywords']['keywords'] ?? []),
            startDatePrecision: $start ? 'day' : null,
            synopsisPtBr: ($pt['overview'] ?? '') ?: null,
        );
    }

    /** "Série: Temporada", sem repetir a série quando o nome da temporada já a traz. */
    private static function seasonTitle(string $show, string $suffix): string
    {
        return match (true) {
            $suffix === '' => $show,
            mb_stripos($suffix, $show) !== false => $suffix,
            default => "{$show}: {$suffix}",
        };
    }

    /**
     * Nome da temporada para o título: vazio na primeira com nome genérico ("Season 1").
     */
    private static function seasonSuffix(string $name, int $number, string $generic = 'Season'): string
    {
        if ($number === 0) {
            return $generic === 'Season' ? 'Specials' : 'Especiais';
        }
        $isGeneric = $name === '' || preg_match('/^(season|temporada|series)\s*\d+$/i', trim($name));

        return match (true) {
            ! $isGeneric => trim($name),
            $number === 1 => '',
            default => "{$generic} {$number}",
        };
    }

    /**
     * @param  list<array<string, mixed>>  $translations
     * @return array<string, string>
     */
    private static function portuguese(array $translations): array
    {
        $pick = null;
        foreach ($translations as $translation) {
            if (($translation['iso_639_1'] ?? null) !== 'pt') {
                continue;
            }
            if (($translation['iso_3166_1'] ?? null) === 'BR') {
                return array_map('strval', array_filter($translation['data'] ?? [], 'is_scalar'));
            }
            $pick ??= $translation;
        }

        return $pick ? array_map('strval', array_filter($pick['data'] ?? [], 'is_scalar')) : [];
    }

    /**
     * Temporada de estreia e o ano dela. Estreia no fim do último mês de uma temporada conta na
     * seguinte, como nas grades de anime (fim de dezembro já é inverno do ano seguinte).
     *
     * @return array{0: ?string, 1: ?int}
     */
    private static function seasonOf(?string $date): array
    {
        if ($date === null) {
            return [null, null];
        }
        $year = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2);
        if ($month % 3 === 0 && (int) substr($date, 8, 2) >= 25) {
            $year += intdiv($month, 12);
            $month = $month % 12 + 1;
        }

        return [['WINTER', 'SPRING', 'SUMMER', 'FALL'][intdiv($month - 1, 3)] ?? null, $year];
    }

    /** "Animation" vale para todos; fica fora. */
    private static function genres(array $genres): ?array
    {
        $mapped = array_values(array_map(
            fn (array $genre) => ['id' => (int) $genre['id'], 'mal_id' => null, 'name' => (string) $genre['name']],
            array_filter($genres, fn (array $genre) => (int) ($genre['id'] ?? 0) !== self::ANIMATION_GENRE),
        ));

        return $mapped ?: null;
    }

    private static function images(?string $poster, ?string $backdrop): ?array
    {
        $base = rtrim((string) config('services.tmdb.image_base_url'), '/');
        $images = [];
        if ($poster) {
            $images[] = ['type' => 'cover', 'url' => "{$base}/w500{$poster}"];
        }
        if ($backdrop) {
            $images[] = ['type' => 'banner', 'url' => "{$base}/w1280{$backdrop}"];
        }

        return $images ?: null;
    }

    private static function studios(array $companies): ?array
    {
        $mapped = array_map(fn (array $company) => [
            'id' => (int) $company['id'], 'name' => (string) $company['name'], 'is_animation_studio' => true, 'url' => null, 'is_main' => true,
        ], $companies);

        return $mapped ?: null;
    }

    private static function tags(array $keywords): ?array
    {
        $mapped = array_map(fn (array $keyword) => [
            'id' => (int) $keyword['id'], 'name' => (string) $keyword['name'], 'description' => null, 'category' => null,
            'is_general_spoiler' => false, 'is_adult' => false, 'rank' => null, 'is_media_spoiler' => false,
        ], $keywords);

        return $mapped ?: null;
    }
}
