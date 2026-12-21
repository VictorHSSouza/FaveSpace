<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterNickname;
use App\Models\Franchise;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CatalogSearch
{
    public const ANIME_SORTS = ['title', 'score', 'popularity', 'start_date', 'season_year', 'episodes'];

    public const FRANCHISE_SORTS = ['title', 'score', 'popularity', 'start_date', 'season_year', 'episodes', 'seasons_count'];

    public const CHARACTER_SORTS = ['name', 'favourites', 'created_at'];

    public static function anime(array $filters, ?Builder $query = null): Builder
    {
        $query = ($query ?? Anime::query())->forActiveProvider()->withoutHentai();
        foreach (['q', 'title'] as $field) {
            if (isset($filters[$field])) {
                QueryFilters::text($query, ['animes.title', 'animes.title_english', 'animes.title_japanese'], $filters[$field]);
            }
        }
        self::categories($query, $filters);
        $year = QueryFilters::year('animes');
        foreach (['year', 'season_year'] as $field) {
            if (isset($filters[$field])) {
                $query->whereRaw("({$year}) = CAST(? AS INTEGER)", [$filters[$field]]);
            }
        }
        self::years($query, $year, $filters);
        QueryFilters::range($query, 'animes.score', $filters, 'score');
        QueryFilters::range($query, 'animes.episodes', $filters, 'episodes');
        self::relations($query, $filters);

        return QueryFilters::order($query, [
            'title' => QueryFilters::displayTitle('animes'), 'score' => 'animes.score', 'popularity' => 'animes.popularity',
            'start_date' => 'animes.start_date', 'season_year' => $year, 'episodes' => 'animes.episodes',
        ], $filters, 'title');
    }

    /** Filtros de franquia que dependem do resumo dos animes dela. */
    private const SUMMARY_FILTERS = ['year', 'season_year', 'year_from', 'year_to', 'score_min', 'score_max', 'episodes_min', 'episodes_max', 'seasons_min', 'seasons_max'];

    public static function franchiseBase(bool $summary = true): Builder
    {
        $query = Franchise::forActiveProvider()->where('franchises.listed', true)->select('franchises.*');
        if (! $summary) {
            return $query;
        }
        $summaries = Anime::query()->select('franchise_id')->groupBy('franchise_id')
            ->selectRaw('COUNT(*) AS seasons_count, SUM(COALESCE(episodes, 0)) AS episodes_total, ROUND(CAST(AVG(score) AS NUMERIC), 2) AS score_average, MAX(NULLIF(popularity, 0)) AS popularity_max, MIN(start_date) AS start_date')
            ->selectRaw('COALESCE(MIN(season_year), CAST(SUBSTR(CAST(MIN(start_date) AS TEXT), 1, 4) AS INTEGER)) AS year_start');

        return $query->joinSub($summaries, 'catalog_summary', fn ($join) => $join->on('catalog_summary.franchise_id', '=', 'franchises.id'));
    }

    public static function franchise(array $filters): Builder
    {
        $query = self::franchiseBase(summary: (bool) array_intersect(self::SUMMARY_FILTERS, array_keys($filters)) || ($filters['sort'] ?? 'title') !== 'title');
        foreach (['q', 'title'] as $field) {
            if (isset($filters[$field])) {
                self::franchiseText($query, $filters[$field]);
            }
        }
        if (array_intersect(['type', 'status', 'season'], array_keys($filters))) {
            $query->whereHas('animes', fn (Builder $animes) => self::categories($animes, $filters));
        }
        foreach (['year', 'season_year'] as $field) {
            if (isset($filters[$field])) {
                $query->whereRaw('catalog_summary.year_start = CAST(? AS INTEGER)', [$filters[$field]]);
            }
        }
        self::years($query, 'catalog_summary.year_start', $filters);
        foreach (['score' => 'score_average', 'episodes' => 'episodes_total', 'seasons' => 'seasons_count'] as $prefix => $column) {
            QueryFilters::range($query, 'catalog_summary.'.$column, $filters, $prefix);
        }
        self::relations($query, $filters, 'animes.');

        return QueryFilters::order($query, [
            'title' => QueryFilters::displayTitle('franchises'), 'score' => 'catalog_summary.score_average', 'popularity' => 'catalog_summary.popularity_max',
            'start_date' => 'catalog_summary.start_date', 'season_year' => 'catalog_summary.year_start',
            'episodes' => 'catalog_summary.episodes_total', 'seasons_count' => 'catalog_summary.seasons_count',
        ], $filters, 'title');
    }

    public static function franchiseText(Builder $query, string $term): void
    {
        $titles = Franchise::query()->toBase()->select('franchises.id');
        QueryFilters::text($titles, ['franchises.title', 'franchises.title_english'], $term);
        $animes = Anime::query()->toBase()->select('animes.franchise_id')->whereNotNull('animes.franchise_id');
        QueryFilters::text($animes, ['animes.title', 'animes.title_english', 'animes.title_japanese'], $term);
        $query->whereIn('franchises.id', $titles->union($animes));
    }

    public static function character(array $filters, ?Builder $query = null, ?User $viewer = null): Builder
    {
        $query = ($query ?? Character::query())->listable();
        foreach (['q', 'name'] as $field) {
            if (! isset($filters[$field])) {
                continue;
            }
            $matches = Character::query()->toBase()->select('characters.id');
            QueryFilters::text($matches, ['characters.name', 'characters.name_kanji'], $filters[$field]);
            if ($field === 'q') {
                $nicknames = CharacterNickname::query()->visible()->toBase()->select('character_nicknames.character_id');
                QueryFilters::text($nicknames, ['character_nicknames.nickname'], $filters[$field]);
                $matches->union($nicknames);
            }
            $query->whereIn('characters.id', $matches);
        }
        foreach (['gender', 'age', 'blood_type'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        QueryFilters::range($query, 'characters.favourites', $filters, 'favourites');
        if (array_intersect(['anime_id', 'franchise_id', 'role'], array_keys($filters))) {
            $query->whereHas('animes', function (Builder $animes) use ($filters): void {
                $animes->forActiveProvider()->withoutHentai();
                foreach (['anime_id' => 'animes.id', 'franchise_id' => 'animes.franchise_id', 'role' => 'anime_character.role'] as $field => $column) {
                    if (isset($filters[$field])) {
                        $animes->where($column, $filters[$field]);
                    }
                }
                $animes->whereHas('franchise', fn (Builder $franchises) => $franchises->forActiveProvider()->withoutHentai());
            });
        }

        if (isset($filters['q']) && trim($filters['q']) !== '' && ! isset($filters['sort'])) {
            return self::relevance($query, $filters['q'], $viewer);
        }

        return QueryFilters::order($query, ['name' => 'characters.name', 'favourites' => 'characters.favourites', 'created_at' => 'characters.created_at'], $filters, 'name');
    }

    /**
     * Busca com texto e sem ordem pedida: primeiro o nome que começa com o texto (ou o apelido que
     * começa com ele como palavra inteira), depois o que tem uma palavra começando com ele (ou o
     * apelido que o tem como palavra), e por fim o resto. Em cada faixa, vêm
     * os mais favoritados, com peso dez para os de franquias da biblioteca de quem busca. Na ordem
     * alfabética, "Fern" ficava atrás de "Anton Ferner".
     */
    private static function relevance(Builder $query, string $term, ?User $viewer): Builder
    {
        $term = mb_strtolower(trim($term));
        $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
        // Apelido conta como nome quando o texto é uma palavra inteira dele: "Deku (デク)" põe o Izuku
        // na faixa de "deku", mas "Gonpachirou" (Tanjirou) não passa Gon Freecss na de "gon".
        $nickname = fn (string $where) => "EXISTS (SELECT 1 FROM character_nicknames WHERE character_nicknames.character_id = characters.id AND character_nicknames.hidden_at IS NULL AND ({$where}))";
        $first = $nickname("LOWER(character_nicknames.nickname) = ? OR LOWER(character_nicknames.nickname) LIKE ? ESCAPE '!' OR LOWER(character_nicknames.nickname) LIKE ? ESCAPE '!'");
        $inner = $nickname("LOWER(character_nicknames.nickname) LIKE ? ESCAPE '!' OR LOWER(character_nicknames.nickname) LIKE ? ESCAPE '!'");
        $query->orderByRaw(
            "CASE WHEN LOWER(characters.name) LIKE ? ESCAPE '!' OR {$first} THEN 0
                WHEN LOWER(characters.name) LIKE ? ESCAPE '!' OR {$inner} THEN 1
                ELSE 2 END",
            [$like.'%', $term, $like.' %', $like.' (%', '% '.$like.'%', '% '.$like, '% '.$like.' %'],
        );
        // O peso da biblioteca multiplica os favoritos em vez de passar na frente de tudo: assim um
        // figurante de um anime que a pessoa viu não toma o lugar de Gon Freecss na busca por "gon".
        $library = $viewer
            ? 'CASE WHEN EXISTS (SELECT 1 FROM anime_character JOIN animes ON animes.id = anime_character.anime_id JOIN franchise_lists ON franchise_lists.franchise_id = animes.franchise_id WHERE anime_character.character_id = characters.id AND franchise_lists.user_id = ?) THEN 10 ELSE 1 END'
            : '1';

        return $query->orderByRaw("(COALESCE(characters.favourites, 0) + 1) * {$library} DESC", $viewer ? [$viewer->id] : [])
            ->orderBy('characters.id');
    }

    private static function categories(Builder $query, array $filters): void
    {
        foreach (['type', 'status', 'season'] as $column) {
            if (isset($filters[$column])) {
                $query->where('animes.'.$column, $filters[$column]);
            }
        }
    }

    private static function years(Builder $query, string $expression, array $filters): void
    {
        foreach (['year_from' => '>=', 'year_to' => '<='] as $field => $operator) {
            if (isset($filters[$field])) {
                $query->whereRaw("({$expression}) {$operator} CAST(? AS INTEGER)", [$filters[$field]]);
            }
        }
    }

    private static function relations(Builder $query, array $filters, string $prefix = ''): void
    {
        foreach (['genres' => 'genre', 'tags' => 'tag', 'studios' => 'studio'] as $relation => $singular) {
            $constrain = function (Builder $related) use ($relation): void {
                $related->where($relation.'.source', config('services.anime.provider'));
                if ($relation === 'tags') {
                    $related->where('tags.is_adult', false);
                }
            };
            foreach ($filters[$singular.'_ids'] ?? [] as $id) {
                $query->whereHas($prefix.$relation, function (Builder $related) use ($constrain, $relation, $id): void {
                    $constrain($related);
                    $related->where($relation.'.id', $id);
                });
            }
            foreach (QueryFilters::values($filters[$relation] ?? $filters[$singular] ?? null) as $name) {
                $query->whereHas($prefix.$relation, function (Builder $related) use ($constrain, $relation, $name): void {
                    $constrain($related);
                    QueryFilters::text($related, $relation === 'genres' ? ['genres.name', 'genres.slug'] : [$relation.'.name'], $name);
                });
            }
        }
    }
}
