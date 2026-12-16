<?php

namespace App\Jobs;

use App\Models\FeedEvent;
use App\Services\FollowedActivity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Avisa quem ligou o sininho de uma pessoa que ela publicou uma resenha ou concluiu um anime. */
class NotifyFollowedActivity implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $eventId)
    {
        $this->afterCommit();
    }

    public function handle(FollowedActivity $activity): void
    {
        if ($event = FeedEvent::find($this->eventId)) {
            $activity->notify($event);
        }
    }
}
