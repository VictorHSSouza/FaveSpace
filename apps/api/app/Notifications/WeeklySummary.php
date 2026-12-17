<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Resumo da semana anterior, sem autor: é aviso do sistema (comando summary:weekly). Guarda os
 * números de quando foi enviado; a página do resumo calcula a semana de novo, com os detalhes.
 */
class WeeklySummary extends Notification
{
    /** @param  array{completed_count: int, episodes: int, reviews_count: int, new_followers: int, achievements: int}  $counts */
    public function __construct(public string $weekStart, public array $counts) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => 'weekly_summary', 'week_start' => $this->weekStart, ...$this->counts];
    }
}
