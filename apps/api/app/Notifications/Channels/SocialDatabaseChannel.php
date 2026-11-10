<?php

namespace App\Notifications\Channels;

use App\Services\NotificationVisibility;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

class SocialDatabaseChannel extends DatabaseChannel
{
    public function __construct(private NotificationVisibility $visibility) {}

    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);

        return [...$payload, ...$this->visibility->references(get_class($notification), $payload['data'])];
    }
}
