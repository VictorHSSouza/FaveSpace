<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\DatabaseNotification;

class SocialNotification extends DatabaseNotification
{
    protected $table = 'notifications';

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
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

    public function franchiseList(): BelongsTo
    {
        return $this->belongsTo(FranchiseList::class);
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->whereHas('actor', fn ($users) => $users->active())->whereNotIn('actor_id', $viewer->blockedUserIds())
            ->where(function (Builder $kinds) use ($viewer): void {
                $kinds->where(function (Builder $reviews) use ($viewer): void {
                    $reviews->whereIn('social_kind', ['review_like', 'review_share'])
                        ->where(fn (Builder $targets) => $targets
                            ->whereHas('franchiseListReview', fn ($target) => $target->visibleTo($viewer))
                            ->orWhereHas('animeListReview', fn ($target) => $target->visibleTo($viewer)));
                })->orWhere(fn (Builder $comments) => $comments->where('social_kind', 'review_comment')
                    ->whereHas('reviewComment', fn ($comment) => $comment->visibleTo($viewer)))
                    ->orWhere(fn (Builder $lists) => $lists->where('social_kind', 'list_favorite')
                        ->whereHas('franchiseList', fn ($list) => $list->visibleTo($viewer)->where('visibility', '<>', 'private')))
                    ->orWhere(fn (Builder $invites) => $invites->where('social_kind', 'close_friend_invitation')
                        ->whereHas('closeFriendMembership', fn ($members) => $members->availableTo($viewer)->where('member_id', $viewer->id)->whereNull('accepted_at')));
            });
    }

    public function closeFriendMembership(): BelongsTo
    {
        return $this->belongsTo(CloseFriendMembership::class);
    }
}
