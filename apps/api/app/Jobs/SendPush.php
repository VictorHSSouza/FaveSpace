<?php

namespace App\Jobs;

use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\PushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Envia uma notificação aos aparelhos de uma pessoa, conferindo tudo de novo na hora. */
class SendPush implements ShouldQueue
{
    use Queueable;

    public const MESSAGE = 'message';

    public const SOCIAL = 'social';

    /** Espera antes de cada nova tentativa, quando o serviço está ocupado ou fora do ar. */
    private const RETRY_SECONDS = [60, 300, 900];

    /** As novas tentativas são jobs próprios, só para os aparelhos que faltaram. */
    public int $tries = 1;

    public int $timeout = 55;

    /** @param  list<int>|null  $deviceIds  só estes aparelhos, numa nova tentativa */
    public function __construct(public int $userId, public string $source, public string $reference, public ?array $deviceIds = null, public int $round = 0)
    {
        $this->onQueue('push');
        $this->afterCommit();
    }

    public function handle(PushNotifier $notifier, PushSender $sender): void
    {
        $user = User::active()->find($this->userId);
        if (! $user || ! PushSender::enabled()) {
            return;
        }
        $retrying = $this->deviceIds !== null;
        $content = $this->source === self::MESSAGE
            ? $notifier->message($user, (int) $this->reference)
            : $notifier->social($user, $this->reference, $retrying);
        if ($content === null || ($this->source === self::MESSAGE && ! $retrying && ! $this->claim($content['participant']))) {
            return;
        }

        $later = [];
        $wait = 0;
        foreach ($user->pushSubscriptions()->when($retrying, fn ($query) => $query->whereKey($this->deviceIds))->orderBy('id')->get() as $device) {
            $result = $sender->send($device, $content['payload'], $content['options']);
            if ($result['status'] === PushSender::RETRY) {
                $later[] = $device->id;
                $wait = max($wait, $result['retry_after']);
            }
        }
        if ($later !== [] && isset(self::RETRY_SECONDS[$this->round])) {
            $this->again(max($wait, self::RETRY_SECONDS[$this->round]), $later, $this->round + 1);
        }
    }

    /**
     * Reserva a vez da conversa: no máximo um aviso por intervalo. Uma mensagem que chega antes
     * disso espera o fim dele; se outra mais nova chegar, é ela que espera.
     */
    private function claim(ConversationParticipant $participant): bool
    {
        $opens = now()->subMinutes(PushNotifier::CONVERSATION_MINUTES);
        $claimed = ConversationParticipant::whereKey($participant->id)
            ->where(fn ($query) => $query->whereNull('last_pushed_at')->orWhere('last_pushed_at', '<=', $opens))
            ->update(['last_pushed_at' => now()]);
        if ($claimed) {
            return true;
        }

        $last = $participant->fresh()->last_pushed_at;
        $message = Message::find((int) $this->reference);
        $newer = Message::where('conversation_id', $message->conversation_id)->where('sender_id', $message->sender_id)->where('id', '>', $message->id)->exists();
        // Se a mensagem já existia no último aviso, ele valeu por ela.
        if (! $newer && $message->created_at->gt($last)) {
            $this->again((int) ceil(now()->diffInSeconds($last->copy()->addMinutes(PushNotifier::CONVERSATION_MINUTES), true)) + 1, null, 0);
        }

        return false;
    }

    /** @param  list<int>|null  $deviceIds */
    private function again(int $seconds, ?array $deviceIds, int $round): void
    {
        // A fila `sync` ignora a espera e repetiria sem parar.
        if (config('queue.default') !== 'sync') {
            self::dispatch($this->userId, $this->source, $this->reference, $deviceIds, $round)->delay($seconds);
        }
    }
}
