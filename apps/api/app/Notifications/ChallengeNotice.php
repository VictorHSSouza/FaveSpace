<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Aviso de desafio, sem autor: é aviso do sistema (App\Services\ChallengeNotices).
 *
 * - `opened`: desafios que começaram a valer; `challenge_ids` junta os que abriram no mesmo dia.
 * - `ending`: falta um dia para acabar um desafio em que a pessoa ainda não votou.
 * - `results`: o desafio em que ela votou acabou; guarda o 1º lugar e onde ficou o 1º dela.
 * - `approved` e `rejected`: a resposta à sugestão de desafio que ela mandou; a recusa pode
 *   levar o motivo escrito pela moderação (`reason`).
 */
class ChallengeNotice extends Notification
{
    public const ACTIONS = ['opened', 'ending', 'results', 'approved', 'rejected'];

    /** @param  array<string, mixed>  $extra */
    public function __construct(public string $action, public int $challengeId, public array $extra = []) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['action' => $this->action, 'challenge_id' => $this->challengeId, ...$this->extra];
    }
}
