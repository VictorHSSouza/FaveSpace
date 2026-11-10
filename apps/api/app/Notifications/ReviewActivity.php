<?php

namespace App\Notifications;

use App\Models\ReviewComment;
use App\Models\User;
use App\Services\ReviewAccessService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ReviewActivity extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $kind, public int $reviewId, public int $actorId, public string $action, public ?int $commentId = null)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! User::active()->whereKey($notifiable->id)->exists() || ! User::active()->whereKey($this->actorId)->exists()) {
            return false;
        }
        if ($this->commentId !== null && ! ReviewComment::visibleTo($notifiable)->whereKey($this->commentId)->exists()) {
            return false;
        }

        return ! $notifiable->hasBlockedInteractionWith($this->actorId)
            && app(ReviewAccessService::class)->canRead($notifiable, $this->kind, $this->reviewId);
    }

    public function toArray(object $notifiable): array
    {
        return ['review_kind' => $this->kind, 'review_id' => $this->reviewId, 'actor_id' => $this->actorId, 'action' => $this->action, 'comment_id' => $this->commentId];
    }
}
