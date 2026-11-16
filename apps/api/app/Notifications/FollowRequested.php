<?php

namespace App\Notifications;

use App\Models\FollowRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class FollowRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $requestId, public int $actorId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return FollowRequest::availableTo($notifiable)->whereKey($this->requestId)->where('target_id', $notifiable->id)->where('requester_id', $this->actorId)->exists();
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => 'follow_requested', 'follow_request_id' => $this->requestId, 'actor_id' => $this->actorId];
    }
}
