<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogFavorite extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'folder_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function franchiseList(): BelongsTo
    {
        return $this->belongsTo(FranchiseList::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(FavoriteFolder::class);
    }

    public function target(): Anime|Franchise|FranchiseList|Character|null
    {
        return match (true) {
            $this->anime_id !== null => $this->anime,
            $this->franchise_id !== null => $this->franchise,
            $this->character_id !== null => $this->character,
            default => $this->franchiseList,
        };
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if (! $viewer->can('anime.view')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $targets) => $targets
            ->whereHas('anime', fn (Builder $animes) => $animes->forActiveProvider()->withoutHentai())
            ->orWhereHas('franchise', fn (Builder $franchises) => $franchises->forActiveProvider()->withoutHentai())
            ->orWhereHas('franchiseList', fn (Builder $lists) => $lists->visibleTo($viewer)->where('visibility', '<>', 'private'))
            ->when($viewer->can('character.view'), fn (Builder $visible) => $visible
                ->orWhereHas('character', fn (Builder $characters) => $characters->forActiveProvider()->withoutAdultOnly())));
    }
}
