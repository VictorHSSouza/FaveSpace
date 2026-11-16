<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class FollowAccepted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $followId, public int $actorId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return User::active()->whereKey($this->actorId)->exists() && User::active()->whereKey($notifiable->id)->exists()
            && ! $notifiable->hasBlockedInteractionWith($this->actorId)
            && DB::table('follows')->where('id', $this->followId)->where('follower_id', $notifiable->id)->where('following_id', $this->actorId)->exists();
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => 'follow_accepted', 'follow_id' => $this->followId, 'actor_id' => $this->actorId];
    }
}
