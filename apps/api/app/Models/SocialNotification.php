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

    public function characterListReview(): BelongsTo
    {
        return $this->belongsTo(CharacterListReview::class);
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

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    public function characterQuote(): BelongsTo
    {
        return $this->belongsTo(CharacterQuote::class);
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->where(fn (Builder $visible) => $visible
            // Aviso do sistema (sem autor): a temporada continua na própria biblioteca de quem vê.
            ->where(fn (Builder $premieres) => $premieres->where('social_kind', 'season_premiere')->whereNotNull('anime_id')
                ->whereHas('franchiseList', fn ($list) => $list->where('user_id', $viewer->id)))
            ->orWhereIn('social_kind', ['achievement', 'weekly_summary'])
            // Desafios: o desafio continua publicado; a resposta a uma sugestão, para quem a mandou.
            ->orWhere(fn (Builder $challenges) => $challenges->whereIn('social_kind', ['challenge_opened', 'challenge_ending', 'challenge_results'])
                ->whereHas('challenge', fn ($challenge) => $challenge->published()))
            ->orWhere(fn (Builder $suggestions) => $suggestions->where('social_kind', 'challenge_suggestion')
                ->whereHas('challenge', fn ($challenge) => $challenge->where('suggested_by', $viewer->id)))
            // Citação sugerida: para quem a mandou, enquanto o personagem continua no site.
            ->orWhere(fn (Builder $quotes) => $quotes->where('social_kind', 'quote_suggestion')
                ->whereHas('characterQuote', fn ($quote) => $quote->where('submitted_by', $viewer->id)
                    ->whereHas('character', fn ($character) => $character->forActiveProvider()->withoutAdultOnly())))
            ->orWhere(fn (Builder $social) => $this->socialVisibleTo($social, $viewer)));
    }

    /** Notificações com autor: ele continua ativo, não está bloqueado e o alvo ainda é visível. */
    private function socialVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->whereHas('actor', fn ($users) => $users->active())->whereNotIn('actor_id', $viewer->blockedUserIds())
            ->where(function (Builder $kinds) use ($viewer): void {
                $kinds->where(function (Builder $reviews) use ($viewer): void {
                    $reviews->whereIn('social_kind', ['review_like', 'review_share', 'followed_activity'])
                        ->where(fn (Builder $targets) => $targets
                            ->whereHas('franchiseListReview', fn ($target) => $target->visibleTo($viewer))
                            ->orWhereHas('characterListReview', fn ($target) => $target->visibleTo($viewer))
                            ->orWhereHas('animeListReview', fn ($target) => $target->visibleTo($viewer)));
                })->orWhere(fn (Builder $comments) => $comments->whereIn('social_kind', ['review_comment', 'review_mention'])
                    ->whereHas('reviewComment', fn ($comment) => $comment->visibleTo($viewer)))
                    ->orWhere(fn (Builder $lists) => $lists->where('social_kind', 'list_favorite')
                        ->whereHas('franchiseList', fn ($list) => $list->visibleTo($viewer)->where('visibility', '<>', 'private')))
                    ->orWhere(fn (Builder $completed) => $completed->where('social_kind', 'followed_activity')
                        ->whereHas('franchiseList', fn ($list) => $list->visibleTo($viewer)))
                    ->orWhere(fn (Builder $collections) => $collections->where('social_kind', 'collection_item')
                        ->whereHas('collection', fn ($collection) => $collection->visibleTo($viewer)))
                    ->orWhere(fn (Builder $followers) => $followers->where('social_kind', 'new_follower')
                        ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows')->whereColumn('follows.id', 'notifications.follow_id')->whereColumn('follows.follower_id', 'notifications.actor_id')->where('follows.following_id', $viewer->id)))
                    ->orWhere(fn (Builder $requests) => $requests->where('social_kind', 'follow_requested')
                        ->whereHas('followRequest', fn ($pending) => $pending->availableTo($viewer)->where('target_id', $viewer->id)))
                    ->orWhere(fn (Builder $accepted) => $accepted->where('social_kind', 'follow_accepted')
                        ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows')->whereColumn('follows.id', 'notifications.follow_id')->whereColumn('follows.following_id', 'notifications.actor_id')->where('follows.follower_id', $viewer->id)));
            });
    }

    /** O anime ou personagem de um aviso de atividade: o próprio modelo, que tem o título ou o nome. */
    public function activitySubject(): Anime|Franchise|Character|null
    {
        return match (true) {
            $this->anime_list_review_id !== null => $this->animeListReview?->animeList?->anime,
            $this->franchise_list_review_id !== null => $this->franchiseListReview?->franchiseList?->franchise,
            $this->character_list_review_id !== null => $this->characterListReview?->characterList?->character,
            $this->anime_id !== null => $this->anime,
            default => $this->franchiseList?->franchise,
        };
    }

    public function followRequest(): BelongsTo
    {
        return $this->belongsTo(FollowRequest::class);
    }

    public function closeFriendMembership(): BelongsTo
    {
        return $this->belongsTo(CloseFriendMembership::class);
    }
}
