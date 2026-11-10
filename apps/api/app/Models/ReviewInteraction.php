<?php

namespace App\Models;

use App\ReviewInteractionKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewInteraction extends Model
{
    protected $fillable = ['user_id', 'kind'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['kind' => ReviewInteractionKind::class];
    }

    public function franchiseListReview(): BelongsTo
    {
        return $this->belongsTo(FranchiseListReview::class);
    }

    public function animeListReview(): BelongsTo
    {
        return $this->belongsTo(AnimeListReview::class);
    }

    public function reviewComment(): BelongsTo
    {
        return $this->belongsTo(ReviewComment::class);
    }

    public function target(): FranchiseListReview|AnimeListReview|ReviewComment|null
    {
        return match (true) {
            $this->franchise_list_review_id !== null => $this->franchiseListReview,
            $this->anime_list_review_id !== null => $this->animeListReview,
            default => $this->reviewComment,
        };
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->where(fn (Builder $targets) => $targets
            ->whereHas('franchiseListReview', fn (Builder $reviews) => $reviews->visibleTo($viewer))
            ->orWhereHas('animeListReview', fn (Builder $reviews) => $reviews->visibleTo($viewer))
            ->orWhereHas('reviewComment', fn (Builder $comments) => $comments->visibleTo($viewer)));
    }
}
