<?php

namespace App\Services;

use App\Jobs\SendPush;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\SocialNotification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Decide quem é avisado no aparelho e com que texto. A fila guarda só IDs: no envio, tudo é
 * conferido de novo (acesso, bloqueio, preferência e se a pessoa já viu no site).
 */
class PushNotifier
{
    /** Tempo para a pessoa ver no site, ou para quem agiu desfazer, antes de tocar o aparelho. */
    public const DELAY_SECONDS = 10;

    /** Uma conversa avisa no máximo uma vez neste intervalo. */
    public const CONVERSATION_MINUTES = 5;

    /** Repetir a mesma ação (curtir e descurtir, pedir e cancelar) não toca de novo na última hora. */
    private const REPEAT_SECONDS = 3600;

    public function __construct(private Messaging $messaging) {}

    public function messageSent(Message $message, Conversation $conversation): void
    {
        $this->queue($conversation->otherUserId($message->sender_id), SendPush::MESSAGE, (string) $message->id);
    }

    public function socialNotification(User $recipient, SocialNotification $notification): void
    {
        $this->queue($recipient->id, SendPush::SOCIAL, $notification->id);
    }

    private function queue(int $userId, string $source, string $reference): void
    {
        // Sem aparelho cadastrado, o caso mais comum, nada entra na fila.
        if (! PushSender::enabled() || ! User::active()->whereKey($userId)->whereHas('pushSubscriptions')->exists()) {
            return;
        }
        SendPush::dispatch($userId, $source, $reference)->delay(self::DELAY_SECONDS);
    }

    /**
     * Conteúdo da notificação de uma mensagem, ou null quando ela não deve mais sair.
     *
     * @return array{payload: array<string, mixed>, options: array<string, string>, participant: ConversationParticipant}|null
     */
    public function message(User $recipient, int $messageId): ?array
    {
        $message = Message::with('conversation', 'sender')->find($messageId);
        $conversation = $message?->conversation;
        if (! $message || $message->isGone() || $message->sender_id === $recipient->id || ! $conversation->includes($recipient->id)
            || ! $message->sender || $message->sender->suspended_at !== null || $recipient->hasBlockedInteractionWith($message->sender_id)) {
            return null;
        }
        $mine = $conversation->participants()->where('user_id', $recipient->id)->first();
        if (! $mine || $mine->state === ConversationParticipant::DECLINED || (int) $mine->last_read_message_id >= $message->id) {
            return null;
        }
        $request = $mine->state === ConversationParticipant::REQUEST;
        $preferences = PushPreferences::for($recipient);
        if (! $preferences[$request ? 'message_requests' : 'messages']) {
            return null;
        }
        $title = match (true) {
            // Quem escreve pela primeira vez não escolhe o que aparece na tela bloqueada.
            $request => 'Você tem uma solicitação de mensagem',
            $preferences['hide_names'] => 'Você tem uma mensagem nova',
            default => self::name($message->sender).' enviou uma mensagem',
        };
        $tag = 'conversa-'.$conversation->id;

        return [
            'payload' => self::payload($title, '/mensagens/'.$conversation->id, $tag, $this->messaging->unread($recipient)['conversations']),
            'options' => ['urgency' => 'high', 'topic' => self::topic($tag)],
            'participant' => $mine,
        ];
    }

    /**
     * Conteúdo da notificação de uma interação, ou null quando ela não deve mais sair.
     *
     * @return array{payload: array<string, mixed>, options: array<string, string>}|null
     */
    public function social(User $recipient, string $notificationId, bool $retrying): ?array
    {
        $item = $recipient->notifications()->reorder()->visibleTo($recipient)->whereNull('read_at')->find($notificationId);
        $type = match ($item?->social_kind) {
            'review_comment', 'review_mention' => 'comments',
            'follow_requested', 'follow_accepted', 'new_follower' => 'follows',
            'followed_activity' => 'activity',
            'season_premiere' => 'premieres',
            'collection_item' => 'collections',
            'achievement' => 'achievements',
            'challenge_opened', 'challenge_ending', 'challenge_results', 'challenge_suggestion' => 'challenges',
            'quote_suggestion' => 'quotes',
            'weekly_summary' => 'weekly_summary',
            'review_like', 'review_share', 'list_favorite' => 'reactions',
            default => null,
        };
        $preferences = PushPreferences::for($recipient);
        if ($type === null || ! $preferences[$type]) {
            return null;
        }
        [$title, $path, $tag] = $this->describe($recipient, $item, $preferences['hide_names']);
        // Seguidores novos tocam no máximo uma vez por hora, venham de quem vierem; no sininho aparecem todos.
        $who = $item->social_kind === 'new_follower' ? 'todos' : $item->actor_id;
        if (! $retrying && in_array($type, ['follows', 'reactions'], true)
            && ! Cache::add("push:{$recipient->id}:{$who}:{$tag}", true, self::REPEAT_SECONDS)) {
            return null;
        }

        return [
            'payload' => self::payload($title, $path, $tag, $this->messaging->unread($recipient)['conversations']),
            'options' => ['urgency' => $type === 'reactions' ? 'low' : 'normal', 'topic' => self::topic($tag)],
        ];
    }

    /** @return array{0: string, 1: string, 2: string} título, caminho no site e marca que agrupa */
    private function describe(User $recipient, SocialNotification $item, bool $hideNames): array
    {
        // Estreia é aviso do sistema, sem autor.
        $name = $hideNames || ! $item->actor ? null : self::name($item->actor);
        [$review, $path] = match (true) {
            $item->franchise_list_review_id !== null => [$item->franchiseListReview?->franchiseList?->user_id, '/resenha/anime/'.$item->franchise_list_review_id],
            $item->anime_list_review_id !== null => [$item->animeListReview?->animeList?->franchiseList?->user_id, '/resenha/temporada/'.$item->anime_list_review_id],
            $item->character_list_review_id !== null => [$item->characterListReview?->characterList?->user_id, '/resenha/personagem/'.$item->character_list_review_id],
            default => [null, null],
        };
        $mine = $review === $recipient->id;
        $kind = $item->social_kind;

        return match ($kind) {
            'review_comment' => [$name ? "{$name} comentou em ".($mine ? 'sua resenha' : 'uma resenha') : 'Você tem um comentário novo', $path, 'comentario-'.$item->review_comment_id],
            'review_mention' => [$name ? "{$name} marcou você em um comentário" : 'Marcaram você em um comentário', $path, 'comentario-'.$item->review_comment_id],
            'review_like' => [$name ? "{$name} curtiu sua resenha" : 'Curtiram sua resenha', $path, 'curtida-'.$path],
            'review_share' => [$name ? "{$name} compartilhou sua resenha" : 'Compartilharam sua resenha', $path, 'compartilhada-'.$path],
            'list_favorite' => [$name ? "{$name} salvou um anime da sua biblioteca" : 'Salvaram um anime da sua biblioteca', '/biblioteca/'.$item->franchise_list_id, 'salvo-'.$item->franchise_list_id],
            'follow_requested' => [$name ? "{$name} pediu para seguir você" : 'Você tem um pedido para seguir', '/perfil/'.$item->actor_id, 'pedido-'.$item->actor_id],
            'follow_accepted' => [$name ? "{$name} aceitou seu pedido para seguir" : 'Aceitaram seu pedido para seguir', '/perfil/'.$item->actor_id, 'aceite-'.$item->actor_id],
            'new_follower' => [$name ? "{$name} começou a seguir você" : 'Você tem um seguidor novo', '/perfil/'.$item->actor_id, 'seguidor-novo'],
            'followed_activity' => [$this->activity($item, $name), $path ?? '/perfil/'.$item->actor_id.'/biblioteca/'.$item->franchise_list_id, 'atividade-'.$item->actor_id],
            'season_premiere' => [$this->premiere($item), '/biblioteca/'.$item->franchise_list_id, 'estreia-'.$item->anime_id],
            'collection_item' => [$this->collection($item, $name), '/colecoes/'.$item->collection_id, 'colecao-'.$item->collection_id],
            'achievement' => [$this->achievement($item), '/perfil#conquistas', 'conquista'],
            'challenge_opened', 'challenge_ending', 'challenge_results', 'challenge_suggestion' => $this->challenge($item),
            'quote_suggestion' => $this->quote($item),
            'weekly_summary' => ['Seu resumo da semana chegou', '/retrospectiva/semana/'.($item->data['week_start'] ?? ''), 'resumo-semana'],
        };
    }

    /**
     * Resposta à citação sugerida. O nome do personagem vem do catálogo: pode ir para a tela.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function quote(SocialNotification $item): array
    {
        $character = $item->characterQuote?->character;
        $name = Str::limit($character->name ?? 'um personagem', 80);
        $tag = 'citacao-'.$item->character_quote_id;

        return ($item->data['action'] ?? null) === 'approved'
            ? ["Sua citação de {$name} foi aprovada. Obrigado por ajudar o FaveSpace!", '/personagens/'.$character?->id, $tag]
            : ["Sua sugestão de citação de {$name} não entrou desta vez. Obrigado por contribuir!", '/notificacoes', $tag];
    }

    private function activity(SocialNotification $item, ?string $name): string
    {
        $subject = $item->activitySubject();
        $title = Str::limit($subject?->title_english ?: ($subject?->title ?? $subject?->name ?? ''), 80);
        $name ??= 'Alguém que você acompanha';
        if (($item->data['activity'] ?? null) === 'completed') {
            return "{$name} concluiu {$title}";
        }

        return "{$name} publicou uma resenha de {$title}";
    }

    /** O nome da coleção é texto de outra pessoa: fica fora da tela bloqueada. */
    private function collection(SocialNotification $item, ?string $name): string
    {
        $added = CollectionNotices::summaries(collect([$item]))[$item->id] ?? null;
        $title = Str::limit(($added['title_english'] ?? null) ?: ($added['title'] ?? ''), 80);

        return match (true) {
            $title === '' => 'Uma coleção que você segue tem novidades',
            $name === null => "{$title} entrou em uma coleção que você segue",
            default => "{$name} adicionou {$title} a uma coleção que você segue",
        };
    }

    /**
     * O título do desafio é escrito pela moderação ou por quem sugeriu: pode ir para a tela.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function challenge(SocialNotification $item): array
    {
        $challenge = ChallengeNotices::summaries(collect([$item]))[$item->id] ?? null;
        $title = Str::limit($challenge['title'] ?? '', 80);
        $more = $challenge['more'] ?? 0;
        $winner = implode(' & ', $challenge['winner'] ?? []);
        $text = match ($item->data['action'] ?? null) {
            'opened' => $more ? "Novos desafios: {$title} e mais {$more}" : "Desafio novo: {$title}",
            'ending' => "Falta 1 dia para o desafio {$title} acabar",
            'results' => $winner !== '' ? "Resultado do desafio {$title}: {$winner} em 1º" : "Saiu o resultado do desafio {$title}",
            'approved' => "Sua sugestão de desafio foi aprovada: {$title}",
            default => "Sua sugestão de desafio {$title} não entrou desta vez.".(($challenge['reason'] ?? null) ? ' Motivo: '.Str::limit($challenge['reason'], 120) : ''),
        };
        // Vários desafios novos de uma vez: a lista deles.
        $path = $more ? '/desafios' : '/desafios/'.($challenge['slug'] ?? '');

        return [$text, $path, 'desafio-'.$item->challenge_id.'-'.($item->data['action'] ?? '')];
    }

    private function achievement(SocialNotification $item): string
    {
        $earned = Achievements::summary($item->data['keys'] ?? []);

        return $earned['count'] === 1 ? 'Conquista desbloqueada: '.$earned['name'] : "Você desbloqueou {$earned['count']} conquistas";
    }

    private function premiere(SocialNotification $item): string
    {
        $date = $item->data['start_date'] ?? $item->anime->start_date?->toDateString();
        $title = Str::limit($item->anime->title_english ?: $item->anime->title, 80);

        return $date ? $title.' estreia em '.date('d/m/Y', strtotime($date)) : $title.' estreia em breve';
    }

    /**
     * Formato declarativo da Apple (`web_push: 8030`), que o service worker lê nos outros
     * navegadores. O endereço é completo porque, no iPhone, quem o abre é o sistema.
     *
     * @return array<string, mixed>
     */
    public static function payload(string $title, string $path, string $tag, ?int $unread = null): array
    {
        return [
            'web_push' => 8030,
            'notification' => [
                'title' => $title,
                'lang' => 'pt-BR',
                'tag' => $tag,
                'navigate' => rtrim((string) config('services.frontend_url'), '/').$path,
                ...($unread === null ? [] : ['app_badge' => (string) $unread]),
            ],
        ];
    }

    private static function name(User $user): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', $user->name)), 40);
    }

    /** Até 32 caracteres seguros: no serviço, um aviso ainda não entregue é trocado pelo mais novo. */
    private static function topic(string $tag): string
    {
        return substr(hash('sha256', $tag), 0, 32);
    }
}
