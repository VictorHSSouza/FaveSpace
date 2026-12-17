<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Conquistas alcançadas de uma vez, num aviso só. Sem autor: é aviso do sistema. `quiet` guarda o
 * aviso já lido, para o que a pessoa ganhou usando o site e viu na hora (App\Services\Achievements).
 */
class AchievementUnlocked extends Notification
{
    /** @param  list<string>  $keys */
    public function __construct(public array $keys, public bool $quiet) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => 'achievement', 'keys' => $this->keys];
    }
}
