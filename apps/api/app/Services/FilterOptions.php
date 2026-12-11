<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\Genre;
use App\Models\Studio;
use App\Models\Tag;
use App\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class FilterOptions
{
    /** As opções do catálogo só mudam quando ele é importado, que então as apaga (`forget`). */
    private const TTL = 3600;

    public static function catalog(bool $franchises = false): array
    {
        return Cache::remember(self::key($franchises ? 'franchises' : 'animes'), self::TTL, fn () => self::loadCatalog($franchises));
    }

    public static function characters(): array
    {
        return Cache::remember(self::key('characters'), self::TTL, fn () => self::loadCharacters());
    }

    /** Depois de importar ou reagrupar o catálogo. */
    public static function forget(): void
    {
        foreach (['animes', 'franchises', 'characters'] as $kind) {
            Cache::forget(self::key($kind));
        }
    }

    private static function key(string $kind): string
    {
        return 'catalog-filters:'.config('services.anime.provider').':'.$kind;
    }

    private static function loadCatalog(bool $franchises): array
    {
        $animes = Anime::forActiveProvider()->withoutHentai();
        if ($franchises) {
            $animes->whereHas('franchise', fn (Builder $query) => $query->forActiveProvider()->withoutHentai());
        }

        return [
            'types' => self::values($animes, 'animes.type'),
            'statuses' => self::values($animes, 'animes.status'),
            'seasons' => self::values($animes, 'animes.season'),
            'years' => $franchises
                ? self::values(CatalogSearch::franchiseBase(), 'catalog_summary.year_start')
                : self::values($animes, QueryFilters::year('animes')),
            'sorts' => self::sorts($franchises ? CatalogSearch::FRANCHISE_SORTS : CatalogSearch::ANIME_SORTS),
        ];
    }

    private static function loadCharacters(): array
    {
        $characters = Character::listable();
        $roles = Anime::forActiveProvider()->withoutHentai()
            ->whereHas('franchise', fn (Builder $query) => $query->forActiveProvider()->withoutHentai())
            ->join('anime_character', 'anime_character.anime_id', '=', 'animes.id')
            ->whereIn('anime_character.character_id', (clone $characters)->select('characters.id'));

        return [
            'genders' => self::values($characters, 'characters.gender'),
            'ages' => self::values($characters, 'characters.age'),
            'blood_types' => self::values($characters, 'characters.blood_type'),
            'roles' => self::values($roles, 'anime_character.role'),
            'sorts' => self::sorts(CatalogSearch::CHARACTER_SORTS),
            'library_sorts' => self::sorts(['name', 'score', 'tier', 'created_at', 'updated_at']),
        ];
    }

    public static function libraries(): array
    {
        return [
            'statuses' => AnimeListStatus::query()->orderBy('id')->get(['id', 'status'])
                ->map(fn ($status) => ['value' => $status->id, 'label' => $status->status]),
            'visibilities' => array_map(fn (Visibility $visibility) => ['value' => $visibility->value, 'label' => $visibility->value], Visibility::cases()),
            'list_sorts' => self::sorts(LibrarySearch::LIST_SORTS),
            'season_sorts' => self::sorts(LibrarySearch::SEASON_SORTS),
        ];
    }

    public static function related(string $kind, array $filters): Builder
    {
        [$model, $pivot, $foreignKey] = match ($kind) {
            'genres' => [Genre::class, 'anime_genre', 'genre_id'],
            'tags' => [Tag::class, 'anime_tags', 'tag_id'],
            'studios' => [Studio::class, 'anime_studios', 'studio_id'],
        };
        $query = $model::query()->where($kind.'.source', config('services.anime.provider'));
        if ($kind === 'tags') {
            $query->where('tags.is_adult', false);
        }
        $query->whereExists(DB::table($pivot)->selectRaw('1')->whereColumn($pivot.'.'.$foreignKey, $kind.'.id')
            ->whereIn($pivot.'.anime_id', Anime::forActiveProvider()->withoutHentai()->select('animes.id')));
        if (isset($filters['q'])) {
            QueryFilters::text($query, $kind === 'genres' ? ['genres.name', 'genres.slug'] : [$kind.'.name'], $filters['q']);
        }

        return $query->select($kind === 'genres' ? ['genres.id', 'genres.name', 'genres.slug'] : [$kind.'.id', $kind.'.name'])
            ->orderBy($kind.'.name')->orderBy($kind.'.id');
    }

    private static function values(Builder $base, string $expression): array
    {
        return (clone $base)->reorder()->select([])->selectRaw("{$expression} AS filter_value")->whereRaw("({$expression}) IS NOT NULL")
            ->whereRaw("CAST(({$expression}) AS TEXT) <> ?", [''])->distinct()->orderBy('filter_value')
            ->get()->pluck('filter_value')->map(fn ($value) => ['value' => $value, 'label' => (string) $value])->all();
    }

    private static function sorts(array $values): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => ucwords(str_replace('_', ' ', $value))], $values);
    }
}
