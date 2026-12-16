<?php

namespace App\Notifications;

use App\Models\FeedEvent;
use Illuminate\Notifications\Notification;

/**
 * Resenha nova ou anime concluído de alguém com o sininho ligado. Quem decide se e quando sai é
 * App\Services\FollowedActivity, que já roda na fila.
 */
class FollowedPersonActivity extends Notification
{
    public function __construct(public FeedEvent $event, public ?int $reviewId, public ?int $listId, public ?int $animeId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'action' => 'followed_activity', 'actor_id' => $this->event->user_id, 'activity' => $this->event->kind,
            'subject_type' => $this->event->subject_type, 'subject_id' => $this->event->subject_id,
            'review_id' => $this->reviewId, 'catalog_list_id' => $this->listId, 'anime_id' => $this->animeId,
            'occurred_at' => $this->event->occurred_at->toIso8601String(),
        ];
    }
}
