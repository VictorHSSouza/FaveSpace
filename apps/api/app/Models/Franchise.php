<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogFavorites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
    ];

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    public function scopeWithoutHentai(Builder $query): Builder
    {
        return $query->whereDoesntHave('animes', function (Builder $builder) {
            $builder->where(function (Builder $inner) {
                $inner->where('is_adult', true)
                    ->orWhereHas('genres', fn (Builder $g) => $g->whereRaw('LOWER(name) = ?', ['hentai']));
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
