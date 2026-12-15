<?php

namespace App\Services;

use App\Events\ConversationChanged;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Tempo real das mensagens pelo Laravel Reverb. Desligado, o site segue pela consulta periódica. */
class Realtime
{
    public static function enabled(): bool
    {
        return config('broadcasting.default') === 'reverb';
    }

    /** Chave pública que o navegador usa para conectar, ou null com o tempo real desligado. */
    public static function key(): ?string
    {
        return self::enabled() ? config('broadcasting.connections.reverb.key') : null;
    }

    /**
     * Avisa as duas pessoas, depois da resposta: quem envia nunca espera pelo Reverb. Fica de
     * fora quem já não vê a conversa (suspenso ou bloqueado pela outra pessoa).
     */
    public function conversationChanged(Conversation $conversation, string $kind, int $actorId, ?int $messageId = null): void
    {
        if (! self::enabled()) {
            return;
        }
        defer(function () use ($conversation, $kind, $actorId, $messageId): void {
            $pair = [$conversation->user_low_id, $conversation->user_high_id];
            $blocked = DB::table('user_blocks')->whereIn('blocker_id', $pair)->whereIn('blocked_id', $pair)->pluck('blocked_id')->all();
            $recipients = User::active()->whereKey(array_diff($pair, $blocked))->orderBy('id')->pluck('id')->all();
            if ($recipients !== []) {
                broadcast(new ConversationChanged($recipients, $conversation->id, $kind, $actorId, $messageId))->toOthers();
            }
        });
    }
}
