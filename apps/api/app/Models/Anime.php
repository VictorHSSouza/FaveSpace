<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Anime extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id',
        'mal_id',
        'title',
        'title_english',
        'title_japanese',
        'type',
        'episodes',
        'status',
        'score',
        'popularity',
        'synopsis',
        'season',
        'season_year',
        'start_date',
        'end_date',
        'is_adult',
        'source',
        'franchise_id',
    ];

    protected $casts = [
        'score' => 'float',
        'episodes' => 'integer',
        'external_id' => 'integer',
        'mal_id' => 'integer',
        'popularity' => 'integer',
        'season_year' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_adult' => 'boolean',
        'franchise_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::created(function (Anime $anime) {
            if ($anime->franchise_id === null) {
                $anime->forceFill(['franchise_id' => $anime->id])->saveQuietly();
            }
        });
    }

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    public function scopeWithoutHentai(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $builder) {
                $builder->where('is_adult', false)->orWhereNull('is_adult');
            })
            ->whereDoesntHave('genres', function (Builder $builder) {
                $builder->whereRaw('LOWER(name) = ?', ['hentai']);
            });
    }

    public function scopeFranchiseRoots(Builder $query): Builder
    {
        return $query->whereColumn('id', 'franchise_id');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeSearch(Builder $query, array $filters): Builder
    {
        if (! empty($filters['q'])) {
            $q = $filters['q'];
            $query->where(function (Builder $builder) use ($q) {
                $builder->where('title', 'like', "%{$q}%")
                    ->orWhere('title_english', 'like', "%{$q}%")
                    ->orWhere('title_japanese', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['title'])) {
            $title = $filters['title'];
            $query->where(function (Builder $builder) use ($title) {
                $builder->where('title', 'like', "%{$title}%")
                    ->orWhere('title_english', 'like', "%{$title}%")
                    ->orWhere('title_japanese', 'like', "%{$title}%");
            });
        }

        foreach (['type', 'status', 'season'] as $exact) {
            if (! empty($filters[$exact])) {
                $query->where($exact, $filters[$exact]);
            }
        }

        if (! empty($filters['season_year'])) {
            $query->where('season_year', (int) $filters['season_year']);
        }

        if (! empty($filters['year'])) {
            $year = (int) $filters['year'];
            $query->where(function (Builder $builder) use ($year) {
                $builder->where('season_year', $year)
                    ->orWhereYear('start_date', $year);
            });
        }

        if (! empty($filters['year_from'])) {
            $yearFrom = (int) $filters['year_from'];
            $query->where(function (Builder $builder) use ($yearFrom) {
                $builder->where('season_year', '>=', $yearFrom)
                    ->orWhereYear('start_date', '>=', $yearFrom);
            });
        }

        if (! empty($filters['year_to'])) {
            $yearTo = (int) $filters['year_to'];
            $query->where(function (Builder $builder) use ($yearTo) {
                $builder->where('season_year', '<=', $yearTo)
                    ->orWhereYear('start_date', '<=', $yearTo);
            });
        }

        if (isset($filters['score_min']) && $filters['score_min'] !== null && $filters['score_min'] !== '') {
            $query->where('score', '>=', (float) $filters['score_min']);
        }

        if (isset($filters['score_max']) && $filters['score_max'] !== null && $filters['score_max'] !== '') {
            $query->where('score', '<=', (float) $filters['score_max']);
        }

        if (isset($filters['episodes_min']) && $filters['episodes_min'] !== null && $filters['episodes_min'] !== '') {
            $query->where('episodes', '>=', (int) $filters['episodes_min']);
        }

        if (isset($filters['episodes_max']) && $filters['episodes_max'] !== null && $filters['episodes_max'] !== '') {
            $query->where('episodes', '<=', (int) $filters['episodes_max']);
        }

        $genres = $this->splitList($filters['genres'] ?? $filters['genre'] ?? null);
        foreach ($genres as $genre) {
            $query->whereHas('genres', function (Builder $builder) use ($genre) {
                $builder->where('name', 'like', "%{$genre}%")
                    ->orWhere('slug', 'like', "%{$genre}%");
            });
        }

        $tags = $this->splitList($filters['tags'] ?? $filters['tag'] ?? null);
        foreach ($tags as $tag) {
            $query->whereHas('tags', function (Builder $builder) use ($tag) {
                $builder->where('name', 'like', "%{$tag}%");
            });
        }

        $studios = $this->splitList($filters['studios'] ?? $filters['studio'] ?? null);
        foreach ($studios as $studio) {
            $query->whereHas('studios', function (Builder $builder) use ($studio) {
                $builder->where('name', 'like', "%{$studio}%");
            });
        }

        $sort = $filters['sort'] ?? 'title';
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['title', 'score', 'popularity', 'start_date', 'season_year', 'episodes'];
        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $order);
        }

        return $query;
    }

    /**
     * Search filters applied to franchise roots (matches across franchise members for relations).
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFranchiseSearch(Builder $query, array $filters): Builder
    {
        if (! empty($filters['q']) || ! empty($filters['title'])) {
            $term = $filters['q'] ?? $filters['title'];
            $query->where(function (Builder $builder) use ($term) {
                $builder->where('title', 'like', "%{$term}%")
                    ->orWhere('title_english', 'like', "%{$term}%")
                    ->orWhere('title_japanese', 'like', "%{$term}%")
                    ->orWhereHas('franchiseMembers', function (Builder $members) use ($term) {
                        $members->where('title', 'like', "%{$term}%")
                            ->orWhere('title_english', 'like', "%{$term}%")
                            ->orWhere('title_japanese', 'like', "%{$term}%");
                    });
            });
        }

        foreach (['type', 'status', 'season'] as $exact) {
            if (! empty($filters[$exact])) {
                $value = $filters[$exact];
                $query->whereHas('franchiseMembers', function (Builder $members) use ($exact, $value) {
                    $members->where($exact, $value);
                });
            }
        }

        if (! empty($filters['season_year'])) {
            $year = (int) $filters['season_year'];
            $query->whereHas('franchiseMembers', fn (Builder $m) => $m->where('season_year', $year));
        }

        if (! empty($filters['year'])) {
            $year = (int) $filters['year'];
            $query->whereHas('franchiseMembers', function (Builder $members) use ($year) {
                $members->where('season_year', $year)
                    ->orWhereYear('start_date', $year);
            });
        }

        if (! empty($filters['year_from'])) {
            $yearFrom = (int) $filters['year_from'];
            $query->whereHas('franchiseMembers', function (Builder $members) use ($yearFrom) {
                $members->where('season_year', '>=', $yearFrom)
                    ->orWhereYear('start_date', '>=', $yearFrom);
            });
        }

        if (! empty($filters['year_to'])) {
            $yearTo = (int) $filters['year_to'];
            $query->whereHas('franchiseMembers', function (Builder $members) use ($yearTo) {
                $members->where('season_year', '<=', $yearTo)
                    ->orWhereYear('start_date', '<=', $yearTo);
            });
        }

        if (isset($filters['score_min']) && $filters['score_min'] !== null && $filters['score_min'] !== '') {
            $query->whereHas('franchiseMembers', fn (Builder $m) => $m->where('score', '>=', (float) $filters['score_min']));
        }

        if (isset($filters['score_max']) && $filters['score_max'] !== null && $filters['score_max'] !== '') {
            $query->whereHas('franchiseMembers', fn (Builder $m) => $m->where('score', '<=', (float) $filters['score_max']));
        }

        if (isset($filters['episodes_min']) && $filters['episodes_min'] !== null && $filters['episodes_min'] !== '') {
            $query->whereHas('franchiseMembers', fn (Builder $m) => $m->where('episodes', '>=', (int) $filters['episodes_min']));
        }

        $genres = $this->splitList($filters['genres'] ?? $filters['genre'] ?? null);
        foreach ($genres as $genre) {
            $query->whereHas('franchiseMembers.genres', function (Builder $builder) use ($genre) {
                $builder->where('name', 'like', "%{$genre}%")
                    ->orWhere('slug', 'like', "%{$genre}%");
            });
        }

        $tags = $this->splitList($filters['tags'] ?? $filters['tag'] ?? null);
        foreach ($tags as $tag) {
            $query->whereHas('franchiseMembers.tags', function (Builder $builder) use ($tag) {
                $builder->where('name', 'like', "%{$tag}%");
            });
        }

        $studios = $this->splitList($filters['studios'] ?? $filters['studio'] ?? null);
        foreach ($studios as $studio) {
            $query->whereHas('franchiseMembers.studios', function (Builder $builder) use ($studio) {
                $builder->where('name', 'like', "%{$studio}%");
            });
        }

        if (isset($filters['seasons_min']) && $filters['seasons_min'] !== null && $filters['seasons_min'] !== '') {
            $query->has('franchiseMembers', '>=', (int) $filters['seasons_min']);
        }

        if (isset($filters['seasons_max']) && $filters['seasons_max'] !== null && $filters['seasons_max'] !== '') {
            $query->has('franchiseMembers', '<=', (int) $filters['seasons_max']);
        }

        $sort = $filters['sort'] ?? 'title';
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sort === 'seasons_count') {
            $query->withCount('franchiseMembers as seasons_count')
                ->orderBy('seasons_count', $order);
        } else {
            $allowedSorts = ['title', 'score', 'popularity', 'start_date', 'season_year'];
            if (in_array($sort, $allowedSorts, true)) {
                $query->orderBy($sort, $order);
            }
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function splitList(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $value)
        )));
    }

    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'anime_genre', 'anime_id', 'genre_id')->withTimestamps();
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'anime_character', 'anime_id', 'character_id')
            ->withTimestamps()
            ->withPivot('role');
    }

    public function images(): HasMany
    {
        return $this->hasMany(AnimeImage::class);
    }

    public function studios(): BelongsToMany
    {
        return $this->belongsToMany(Studio::class, 'anime_studios')
            ->withPivot('is_main')
            ->withTimestamps();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'anime_tags')
            ->withPivot(['rank', 'is_media_spoiler'])
            ->withTimestamps();
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'anime_staffs')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function relatedAnimes(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'anime_relations',
            'anime_id',
            'related_anime_id'
        )
            ->withPivot('relation_type')
            ->withTimestamps();
    }

    public function relatedFromAnimes(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'anime_relations',
            'related_anime_id',
            'anime_id'
        )
            ->withPivot('relation_type')
            ->withTimestamps();
    }

    public function franchiseMembers(): HasMany
    {
        return $this->hasMany(self::class, 'franchise_id', 'franchise_id');
    }

    public function coverImageUrl(): ?string
    {
        return $this->images->firstWhere('type', 'cover')?->image_url
            ?? $this->images->first()?->image_url;
    }
}
