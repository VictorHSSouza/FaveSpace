<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;

/**
 * Aviso de que uma conversa mudou. Leva só números, nunca o texto: a tela busca o conteúdo pela
 * API, que confere de novo bloqueio, suspensão e acesso aos anexos.
 */
class ConversationChanged implements ShouldBroadcastNow, ShouldRescue
{
    use InteractsWithSockets;

    /** @param  list<int>  $recipients */
    public function __construct(
        public array $recipients,
        public int $conversationId,
        public string $kind,
        public int $actorId,
        public ?int $messageId = null,
    ) {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('user.'.$id), $this->recipients);
    }

    public function broadcastAs(): string
    {
        return 'conversation.changed';
    }

    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, 'kind' => $this->kind, 'actor_id' => $this->actorId, 'message_id' => $this->messageId];
    }
}
