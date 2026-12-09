<?php

namespace App\Notifications;

use App\Models\AnimeList;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Uma temporada nova de um anime da biblioteca estreia em breve. Sem autor: é aviso do sistema,
 * enviado uma vez por pessoa e temporada pelo comando anime:notify-premieres.
 */
class SeasonPremiering extends Notification
{
    public function __construct(public int $animeId, public int $listId, public string $startDate) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User
            && User::active()->whereKey($notifiable->id)->exists()
            && $notifiable->can('anime.view')
            && AnimeList::query()->where('anime_id', $this->animeId)
                ->whereHas('franchiseList', fn ($list) => $list->whereKey($this->listId)->where('user_id', $notifiable->id))
                ->exists();
    }

    public function toArray(object $notifiable): array
    {
        return ['anime_id' => $this->animeId, 'catalog_list_id' => $this->listId, 'start_date' => $this->startDate, 'action' => 'premiere'];
    }
}
