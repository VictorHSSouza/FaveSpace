<?php

namespace App\Models\Concerns;

use App\Models\ContentReport;
use App\Models\FranchiseListReview;
use App\Models\ReviewComment;
use App\Models\ReviewInteraction;
use App\Models\User;
use App\ReviewInteractionKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasReviewInteractions
{
    public function reviewReferenceColumn(): string
    {
        return $this instanceof FranchiseListReview ? 'franchise_list_review_id' : 'anime_list_review_id';
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ReviewComment::class, $this->reviewReferenceColumn());
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(ReviewInteraction::class, $this->reviewReferenceColumn())->whereHas('user', fn ($users) => $users->active());
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ContentReport::class, $this->reviewReferenceColumn());
    }

    public function scopeWithInteractionCounts(Builder $query, User $viewer): Builder
    {
        return $query->withCount([
            'comments' => fn ($comments) => $comments->visibleTo($viewer),
            'interactions as likes_count' => fn ($interactions) => $interactions->where('kind', ReviewInteractionKind::Like),
            'interactions as shares_count' => fn ($interactions) => $interactions->where('kind', ReviewInteractionKind::Share),
        ]);
    }

    public function scopeWithSavedState(Builder $query, User $viewer): Builder
    {
        $mine = fn ($interactions) => $interactions->where('user_id', $viewer->id)->where('kind', ReviewInteractionKind::Favorite);

        return $query->withExists(['interactions as viewer_favorited' => $mine])->withMax(['interactions as favorite_id' => $mine], 'id');
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if (! $viewer->can('anime.view')) {
            return $query->whereRaw('1 = 0');
        }
        $table = $this->getTable();
        $relation = $this instanceof FranchiseListReview ? 'franchiseList' : 'animeList.franchiseList';

        return $query->whereNull($table.'.hidden_at')->whereHas($relation, function (Builder $lists) use ($viewer, $table): void {
            $lists->available()->whereNotIn('user_id', $viewer->blockedUserIds())
                ->where(fn (Builder $visibility) => $visibility->where('user_id', $viewer->id)
                    ->orWhere(fn (Builder $public) => $public->where('is_public', true)->where($table.'.is_public', true)));
        });
    }
}
