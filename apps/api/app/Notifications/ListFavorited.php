<?php

namespace App\Notifications;

use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ListFavorited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $listId, public int $actorId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return User::active()->whereKey($notifiable->id)->exists() && User::active()->whereKey($this->actorId)->exists()
            && $notifiable->can('anime.view') && ! $notifiable->hasBlockedInteractionWith($this->actorId)
            && FranchiseList::available()->whereKey($this->listId)->where('user_id', $notifiable->id)->where('is_public', true)->exists();
    }

    public function toArray(object $notifiable): array
    {
        return ['catalog_list_id' => $this->listId, 'actor_id' => $this->actorId, 'action' => 'favorite'];
    }
}
