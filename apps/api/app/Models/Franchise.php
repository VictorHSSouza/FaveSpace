<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogFavorites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Franchise extends Model
{
    use HasCatalogFavorites;
    use HasFactory;

    protected $fillable = [
        'source',
        'representative_anime_id',
        'title',
        'title_english',
    ];

    protected $casts = [
        'representative_anime_id' => 'integer',
        'listed' => 'boolean',
    ];

    protected $hidden = ['listed'];

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    /**
     * Grava em `listed` quem aparece no catálogo: tem anime e nenhum adulto ou hentai. A lista
     * percorre o catálogo por essa marca; os itens de cada página são conferidos ao vivo.
     */
    public static function refreshListed(?iterable $ids = null): void
    {
        $visible = self::query()->withoutHentai()->has('animes')->select('franchises.id')->toBase();
        $scope = fn () => DB::table('franchises')
            ->when($ids !== null, fn ($query) => $query->whereIn('id', array_values(array_filter([...$ids]))));

        $scope()->where('listed', false)->whereIn('id', clone $visible)->update(['listed' => true]);
        $scope()->where('listed', true)->whereNotIn('id', clone $visible)->update(['listed' => false]);
    }

    public function scopeWithoutHentai(Builder $query): Builder
    {
        return $query->whereDoesntHave('animes', function (Builder $builder) {
            $builder->where(function (Builder $inner) {
                $inner->where('is_adult', true)
                    ->orWhereIn('animes.id', Anime::hentaiIds());
            });
        });
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(Anime::class, 'representative_anime_id');
    }

    public function animes(): HasMany
    {
        return $this->hasMany(Anime::class, 'franchise_id');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(AnimeVideo::class, 'franchise_id');
    }

    public function lists(): HasMany
    {
        return $this->hasMany(FranchiseList::class);
    }
}
