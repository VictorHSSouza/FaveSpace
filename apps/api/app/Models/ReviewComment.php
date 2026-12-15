<?php

namespace App\Models;

use App\ReviewInteractionKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReviewComment extends Model
{
    protected $fillable = ['user_id', 'body', 'parent_id', 'contains_spoilers'];

    protected function casts(): array
    {
        return ['contains_spoilers' => 'boolean', 'hidden_at' => 'datetime'];
    }

    public function franchiseListReview(): BelongsTo
    {
        return $this->belongsTo(FranchiseListReview::class);
    }

    public function characterListReview(): BelongsTo
    {
        return $this->belongsTo(CharacterListReview::class);
    }

    public function animeListReview(): BelongsTo
    {
        return $this->belongsTo(AnimeListReview::class);
    }

    public function reviewTarget(): FranchiseListReview|AnimeListReview|CharacterListReview|null
    {
        return $this->character_list_review_id !== null ? $this->characterListReview : ($this->franchise_list_review_id !== null ? $this->franchiseListReview : $this->animeListReview);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(ReviewInteraction::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ContentReport::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function scopeWithSavedState(Builder $query, User $viewer): Builder
    {
        $mine = fn ($interactions) => $interactions->where('user_id', $viewer->id)->where('kind', ReviewInteractionKind::Favorite);

        return $query->withExists(['interactions as viewer_favorited' => $mine])->withMax(['interactions as favorite_id' => $mine], 'id');
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->visibleOnShownReview($viewer)
            ->where(fn (Builder $targets) => $targets
                ->whereHas('franchiseListReview', fn (Builder $reviews) => $reviews->visibleTo($viewer))
                ->orWhereHas('characterListReview', fn (Builder $reviews) => $reviews->visibleTo($viewer))
                ->orWhereHas('animeListReview', fn (Builder $reviews) => $reviews->visibleTo($viewer)));
    }

    /**
     * Comentários que o leitor vê numa resenha que já está sendo mostrada a ele: sem conferir de
     * novo a resenha (o que `visibleTo` faz, e pesa). Usado na contagem dos cartões de resenha.
     */
    public function scopeVisibleOnShownReview(Builder $query, User $viewer): Builder
    {
        return $query->whereNull($query->qualifyColumn('hidden_at'))->whereHas('user', fn ($users) => $users->active())->whereNotIn($query->qualifyColumn('user_id'), $viewer->blockedUserIds())
            ->where(fn (Builder $parents) => $parents->whereNull($parents->qualifyColumn('parent_id'))->orWhereHas('parent', fn (Builder $parent) => $parent->whereNull('hidden_at')->whereHas('user', fn ($users) => $users->active())->whereNotIn('user_id', $viewer->blockedUserIds())));
    }
}
