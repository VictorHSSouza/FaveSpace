<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Resposta à citação sugerida, sem autor: aviso do sistema para quem sugeriu.
 * `approved` agradece e leva ao personagem; `rejected` agradece mesmo assim, sem o motivo.
 */
class QuoteReviewed extends Notification
{
    public const ACTIONS = ['approved', 'rejected'];

    public function __construct(public string $action, public int $quoteId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => $this->action, 'character_quote_id' => $this->quoteId];
    }
}
