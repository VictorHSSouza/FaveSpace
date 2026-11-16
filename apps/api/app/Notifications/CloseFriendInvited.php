<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class CloseFriendInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $membershipId, public int $actorId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return false;
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => 'close_friend_invitation', 'membership_id' => $this->membershipId, 'actor_id' => $this->actorId];
    }
}
