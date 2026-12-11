<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogFavorites;
use App\Models\Concerns\HasDescriptions;
use App\Services\CatalogSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Anime extends Model
{
    use HasCatalogFavorites;
    use HasDescriptions;
    use HasFactory;

    /** As descrições publicadas, para a API escolher o idioma (HasDescriptions::describeIn). */
    protected $with = ['approvedDescriptions'];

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
        'season',
        'season_year',
        'start_date',
        'start_date_precision',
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

    /** Texto do provedor, guardado em `descriptions`; a coluna `synopsis` saiu da tabela. */
    protected function synopsis(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->providerDescriptionText());
    }

    protected static function booted(): void
    {
        static::created(function (Anime $anime) {
            if ($anime->franchise_id !== null) {
                return;
            }

            $franchise = Franchise::query()->create([
                'source' => $anime->source,
                'representative_anime_id' => $anime->id,
                'title' => $anime->title,
                'title_english' => $anime->title_english,
            ]);

            $anime->forceFill(['franchise_id' => $franchise->id])->saveQuietly();
            self::refreshFranchises($anime, [$franchise->id]);
        });
        // Mudou de franquia ou de classificação: a marca de listagem das franquias envolvidas.
        static::saved(function (Anime $anime) {
            if (! $anime->wasRecentlyCreated && ! $anime->wasChanged(['franchise_id', 'is_adult'])) {
                return;
            }
            self::refreshFranchises($anime, [$anime->franchise_id, $anime->getRawOriginal('franchise_id')]);
        });
        static::deleted(fn (Anime $anime) => self::refreshFranchises($anime, [$anime->franchise_id]));
    }

    /** Esquemas anteriores à coluna `listed` (testes de migração) não têm o que atualizar. */
    private static function refreshFranchises(Anime $anime, array $ids): void
    {
        if (Schema::connection($anime->getConnectionName())->hasColumn('franchises', 'listed')) {
            Franchise::refreshListed($ids);
        }
    }

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    /**
     * Já tinha estreado na data: não é NOT_YET_RELEASED e começou até ela (sem data de estreia,
     * vale o status do catálogo). Uma temporada que estreou depois não pode ter sido vista então.
     */
    public function scopeReleasedBy(Builder $query, \DateTimeInterface $date): Builder
    {
        return $query
            ->where(fn (Builder $builder) => $builder->whereNull('status')->orWhere('status', '!=', 'NOT_YET_RELEASED'))
            ->where(fn (Builder $builder) => $builder->whereNull('start_date')->orWhereDate('start_date', '<=', $date));
    }

    public function scopeWithoutHentai(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $builder) {
                $builder->where('is_adult', false)->orWhereNull('is_adult');
            })
            ->whereNotIn($query->qualifyColumn('id'), self::hentaiIds());
    }

    /**
     * Ids dos animes do gênero hentai. Não depende da consulta de fora, então o banco resolve uma vez
     * só, em vez de uma vez por anime.
     */
    public static function hentaiIds(): QueryBuilder
    {
        return DB::table('anime_genre')->select('anime_genre.anime_id')
            ->whereIn('anime_genre.genre_id', DB::table('genres')->select('genres.id')->whereRaw('LOWER(genres.name) = ?', ['hentai']));
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function scopeSearch(Builder $query, array $filters): Builder
    {
        return CatalogSearch::anime($filters, $query);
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
