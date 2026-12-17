<?php

namespace App\Notifications\Channels;

use App\Models\SocialNotification;
use App\Models\User;
use App\Notifications\AchievementUnlocked;
use App\Services\NotificationVisibility;
use App\Services\PushNotifier;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

class SocialDatabaseChannel extends DatabaseChannel
{
    public function __construct(private NotificationVisibility $visibility, private PushNotifier $push) {}

    public function send($notifiable, Notification $notification)
    {
        $record = parent::send($notifiable, $notification);
        // Todo aviso do sininho pode tocar também no aparelho, conforme a preferência da pessoa.
        if ($notifiable instanceof User && $record instanceof SocialNotification && $record->read_at === null) {
            $this->push->socialNotification($notifiable, $record);
        }

        return $record;
    }

    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);

        if ($notification instanceof AchievementUnlocked && $notification->quiet) {
            $payload['read_at'] = now();
        }

        return [...$payload, ...$this->visibility->references(get_class($notification), $payload['data'])];
    }
}
