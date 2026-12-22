<?php

namespace App\Models\Concerns;

use App\Models\Anime;
use App\Models\CatalogFavorite;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasCatalogFavorites
{
    public function catalogReferenceColumn(): string
    {
        return match (true) {
            $this instanceof Anime => 'anime_id',
            $this instanceof Franchise => 'franchise_id',
            $this instanceof Character => 'character_id',
            default => 'franchise_list_id',
        };
    }

    public function catalogFavorites(): HasMany
    {
        return $this->hasMany(CatalogFavorite::class, $this->catalogReferenceColumn())->whereHas('user', fn ($users) => $users->active());
    }

    public function scopeWithPublicFavoriteState(Builder $query, User $viewer): Builder
    {
        return $query->withCount('catalogFavorites as favorites_count')
            ->withExists(['catalogFavorites as viewer_favorited' => fn ($favorites) => $favorites->where('user_id', $viewer->id)]);
    }

    public function loadPublicFavoriteState(User $viewer): static
    {
        return $this->loadCount('catalogFavorites as favorites_count')
            ->loadExists(['catalogFavorites as viewer_favorited' => fn ($favorites) => $favorites->where('user_id', $viewer->id)]);
    }
}
