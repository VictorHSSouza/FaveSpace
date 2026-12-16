<?php

namespace App\Models\Concerns;

use App\Models\CharacterListReview;
use App\Models\ContentReport;
use App\Models\FranchiseListReview;
use App\Models\ReviewComment;
use App\Models\ReviewInteraction;
use App\Models\ReviewPublication;
use App\Models\User;
use App\ReviewInteractionKind;
use App\Services\AudienceAccess;
use App\Services\FollowedActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasReviewInteractions
{
    public function reviewReferenceColumn(): string
    {
        return $this instanceof CharacterListReview ? 'character_list_review_id' : ($this instanceof FranchiseListReview ? 'franchise_list_review_id' : 'anime_list_review_id');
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
        return $query->withVersionState()->withCount([
            // A contagem acompanha uma resenha que já está sendo mostrada: não confere a resenha de novo.
            'comments' => fn ($comments) => $comments->visibleOnShownReview($viewer),
            'interactions as likes_count' => fn ($interactions) => $interactions->where('kind', ReviewInteractionKind::Like),
            'interactions as shares_count' => fn ($interactions) => $interactions->where('kind', ReviewInteractionKind::Share),
        ]);
    }

    public function scopeWithSavedState(Builder $query, User $viewer): Builder
    {
        $mine = fn ($interactions) => $interactions->where('user_id', $viewer->id)->where('kind', ReviewInteractionKind::Favorite);

        $liked = fn ($interactions) => $interactions->where('user_id', $viewer->id)->where('kind', ReviewInteractionKind::Like);

        return $query->withExists(['interactions as viewer_favorited' => $mine, 'interactions as viewer_liked' => $liked])
            ->withMax(['interactions as favorite_id' => $mine], 'id');
    }

    public static function bootHasReviewInteractions(): void
    {
        static::creating(function ($review): void {
            $franchise = $review instanceof FranchiseListReview;
            $parent = $review instanceof CharacterListReview ? $review->characterList : ($franchise ? $review->franchiseList : $review->animeList);
            $publication = $parent->reviewPublication()->lockForUpdate()->firstOrFail();
            $review->review_publication_id = $publication->id;
            $review->version_number = 1 + (int) $review->newQuery()->where('review_publication_id', $publication->id)->max('version_number');
            if (! array_key_exists('visibility', $review->getAttributes())) {
                $review->visibility = ($franchise || $review instanceof CharacterListReview) ? $parent->visibility : $parent->franchiseList->visibility;
            }
        });
        static::created(function ($review): void {
            $column = $review instanceof CharacterListReview ? 'current_character_review_id' : ($review instanceof FranchiseListReview ? 'current_franchise_review_id' : 'current_anime_review_id');
            ReviewPublication::whereKey($review->review_publication_id)->update([$column => $review->id]);
            if ($review->version_number > 1) {
                FollowedActivity::reviewReplaced($review->reviewReferenceColumn(), $review->review_publication_id, $review->getTable(), $review->id);
            }
        });
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(ReviewPublication::class, 'review_publication_id');
    }

    public function scopeCurrent(Builder $query): Builder
    {
        $column = $this instanceof CharacterListReview ? 'current_character_review_id' : ($this instanceof FranchiseListReview ? 'current_franchise_review_id' : 'current_anime_review_id');

        return $query->whereHas('publication', fn ($publication) => $publication->whereColumn($column, $this->getTable().'.id'));
    }

    public function scopeWithVersionState(Builder $query): Builder
    {
        $column = $this instanceof CharacterListReview ? 'current_character_review_id' : ($this instanceof FranchiseListReview ? 'current_franchise_review_id' : 'current_anime_review_id');

        return $query->withExists(['publication as is_current' => fn ($publication) => $publication->whereColumn($column, $this->getTable().'.id')]);
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if (! $viewer->can($this instanceof CharacterListReview ? 'character.view' : 'anime.view')) {
            return $query->whereRaw('1 = 0');
        }
        $table = $this->getTable();
        $relation = $this instanceof CharacterListReview ? 'characterList' : ($this instanceof FranchiseListReview ? 'franchiseList' : 'animeList.franchiseList');
        $current = $this instanceof CharacterListReview ? 'current_character_review_id' : ($this instanceof FranchiseListReview ? 'current_franchise_review_id' : 'current_anime_review_id');

        $owner = $this instanceof CharacterListReview ? 'character_lists.user_id' : 'franchise_lists.user_id';

        return $query->whereNull($table.'.hidden_at')->whereHas($relation, function (Builder $lists) use ($viewer, $table, $current, $owner): void {
            $lists->visibleTo($viewer);
            AudienceAccess::constrain($lists, $viewer, $table.'.visibility', $owner);
            $lists->whereExists(function ($publication) use ($viewer, $table, $current, $owner): void {
                $publication->selectRaw('1')->from('review_publications')->whereColumn('review_publications.id', $table.'.review_publication_id')
                    ->where(function ($access) use ($viewer, $table, $current, $owner): void {
                        $access->whereColumn('review_publications.'.$current, $table.'.id')->orWhere(function ($history) use ($viewer, $owner): void {
                            // Reuse the Eloquent audience predicate while retaining the correlated owner.
                            $predicate = ReviewPublication::query();
                            AudienceAccess::constrain($predicate, $viewer, 'review_publications.history_visibility', $owner);
                            $history->addNestedWhereQuery($predicate->getQuery());
                        });
                    });
            });
        });
    }
}
