<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras das mensagens privadas: quem pode começar uma conversa, quem pode enviar e o que cada
 * pessoa vê. Bloqueio (nos dois sentidos) e conta suspensa valem sempre. Conta excluída (ou com
 * exclusão pedida) não some da conversa: aparece como "Conta excluída" e não recebe mais mensagens.
 */
class Messaging
{
    /** Conversas novas por pessoa a cada 24 horas. */
    public const DAILY_NEW = 10;

    /** Conta mais nova que isso só responde. */
    public const NEW_ACCOUNT_HOURS = 24;

    /** A conversa do par, já existente, ou uma nova quando a pessoa pode começar. */
    public function open(User $sender, User $recipient): Conversation
    {
        $this->assertReachable($sender, $recipient);
        [$low, $high] = $sender->id < $recipient->id ? [$sender->id, $recipient->id] : [$recipient->id, $sender->id];
        $existing = Conversation::where('user_low_id', $low)->where('user_high_id', $high)->first();
        if ($existing) {
            return $existing;
        }
        $this->assertCanStart($sender, $recipient);

        return DB::transaction(function () use ($sender, $recipient, $low, $high): Conversation {
            $conversation = Conversation::firstOrCreate(['user_low_id' => $low, 'user_high_id' => $high], ['created_by' => $sender->id]);
            if ($conversation->wasRecentlyCreated) {
                // Quem não segue quem escreve recebe a conversa em Solicitações.
                $follows = $recipient->following()->whereKey($sender->id)->exists();
                $conversation->participants()->createMany([
                    ['user_id' => $sender->id, 'state' => ConversationParticipant::ACTIVE],
                    ['user_id' => $recipient->id, 'state' => $follows ? ConversationParticipant::ACTIVE : ConversationParticipant::REQUEST],
                ]);
            }

            return $conversation;
        });
    }

    /** Participação de quem vê, ou 404: terceiros e quem foi bloqueado não enxergam a conversa. */
    public function participation(User $viewer, Conversation $conversation): ConversationParticipant
    {
        abort_unless($conversation->includes($viewer->id), 404);
        $other = $conversation->otherUserId($viewer->id);
        if (! $this->isDeleted($other)) {
            abort_if(DB::table('user_blocks')->where('blocker_id', $other)->where('blocked_id', $viewer->id)->exists(), 404);
            abort_unless(User::active()->whereKey($other)->exists(), 404);
        }

        return $conversation->participants()->where('user_id', $viewer->id)->firstOrFail();
    }

    /** Motivo para não poder enviar agora, ou null. */
    public function sendBlocker(User $sender, Conversation $conversation, ConversationParticipant $mine): ?string
    {
        $other = $conversation->otherUserId($sender->id);
        if ($this->isDeleted($other)) {
            return 'Esta conta foi excluída.';
        }
        if ($sender->hasBlockedInteractionWith($other)) {
            return 'Vocês não podem trocar mensagens.';
        }
        $theirs = $conversation->participants()->where('user_id', $other)->first();
        // Até a pessoa aceitar, quem começou manda uma mensagem só.
        if ($theirs && $theirs->state !== ConversationParticipant::ACTIVE && $mine->state === ConversationParticipant::ACTIVE
            && $conversation->messages()->where('sender_id', $sender->id)->exists()) {
            return 'Espere a pessoa aceitar a conversa para mandar mais mensagens.';
        }

        return null;
    }

    public function send(User $sender, Conversation $conversation, ConversationParticipant $mine, array $data): Message
    {
        if ($reason = $this->sendBlocker($sender, $conversation, $mine)) {
            throw ValidationException::withMessages(['body' => $reason]);
        }

        return DB::transaction(function () use ($sender, $conversation, $mine, $data): Message {
            $message = $conversation->messages()->create(['sender_id' => $sender->id, ...$data]);
            $conversation->forceFill(['last_message_at' => $message->created_at])->save();
            // Responder uma solicitação é aceitar; quem envia já leu a conversa.
            $mine->forceFill([
                'state' => ConversationParticipant::ACTIVE,
                'last_read_message_id' => $message->id,
            ])->save();

            return $message;
        });
    }

    /**
     * Conversas com mensagem não lida e solicitações à espera.
     *
     * @return array{conversations: int, requests: int}
     */
    public function unread(User $viewer): array
    {
        $count = fn (string $state) => $this->visible($viewer)
            ->whereHas('participants', fn ($mine) => $mine->where('user_id', $viewer->id)->where('state', $state)
                ->whereExists(fn ($messages) => $this->unreadMessages($messages, $viewer->id)))
            ->count();

        return ['conversations' => $count(ConversationParticipant::ACTIVE), 'requests' => $count(ConversationParticipant::REQUEST)];
    }

    /**
     * Conversas que a pessoa vê: com mensagem, a outra conta ativa (ou excluída) e sem ter sido
     * bloqueada por ela. Quem bloqueou continua vendo, só para ler.
     */
    public function visible(User $viewer): Builder
    {
        $other = DB::raw('CASE WHEN user_low_id = '.(int) $viewer->id.' THEN user_high_id ELSE user_low_id END');
        $suspended = User::query()->whereNotNull('suspended_at')
            ->where(fn ($moderation) => $moderation->whereNull('deletion_requested_at')->orWhereColumn('suspended_at', '<>', 'deletion_requested_at'))
            ->select('id');

        return Conversation::query()
            ->where(fn ($pair) => $pair->where('user_low_id', $viewer->id)->orWhere('user_high_id', $viewer->id))
            ->whereNotNull('last_message_at')
            ->where(fn ($reachable) => $reachable->whereNull($other)->orWhere(fn ($present) => $present
                ->whereNotIn($other, $suspended)
                ->whereNotIn($other, DB::table('user_blocks')->where('blocked_id', $viewer->id)->select('blocker_id'))));
    }

    /** Conta apagada ou com exclusão pedida: vira "Conta excluída" nas conversas. */
    public function isDeleted(?int $userId): bool
    {
        return $userId === null || User::pendingDeletion()->whereKey($userId)->exists();
    }

    /** Mensagens da outra pessoa depois da última lida (para `whereExists` dentro dos participantes). */
    private function unreadMessages($messages, int $viewerId): void
    {
        $messages->selectRaw('1')->from('messages')
            ->whereColumn('messages.conversation_id', 'conversation_participants.conversation_id')
            ->where('messages.sender_id', '<>', $viewerId)
            ->whereRaw('messages.id > COALESCE(conversation_participants.last_read_message_id, 0)')
            ->whereNull('messages.deleted_at')->whereNull('messages.hidden_at');
    }

    private function assertReachable(User $sender, User $recipient): void
    {
        if ($sender->id === $recipient->id) {
            throw ValidationException::withMessages(['user_id' => 'Você não pode mandar mensagem para si.']);
        }
        abort_if($recipient->suspended_at !== null || $sender->hasBlockedInteractionWith($recipient->id), 404);
    }

    private function assertCanStart(User $sender, User $recipient): void
    {
        $privacy = $recipient->message_privacy ?? 'everyone';
        $allowed = match ($privacy) {
            'nobody' => false,
            'following' => $recipient->following()->whereKey($sender->id)->exists(),
            default => true,
        };
        if (! $allowed) {
            throw ValidationException::withMessages(['user_id' => 'Esta pessoa não recebe mensagens de quem ela não escolheu.']);
        }
        if ($sender->created_at && $sender->created_at->gt(now()->subHours(self::NEW_ACCOUNT_HOURS))) {
            throw ValidationException::withMessages(['user_id' => 'Contas criadas há menos de 24 horas só respondem mensagens.']);
        }
        if (Conversation::where('created_by', $sender->id)->where('created_at', '>=', now()->subDay())->count() >= self::DAILY_NEW) {
            throw ValidationException::withMessages(['user_id' => 'Você já começou '.self::DAILY_NEW.' conversas hoje. Tente amanhã.']);
        }
    }
}
