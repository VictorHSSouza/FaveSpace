<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReport;
use App\Services\MessageAttachments;
use App\Services\Messaging;
use App\Services\PushNotifier;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    public const PAGE = 30;

    public function __construct(private Messaging $messaging, private MessageAttachments $attachments, private Realtime $realtime, private PushNotifier $push) {}

    /** `before`: mensagens mais antigas (rolando para cima); `after`: as novas desde a última vista. */
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $this->messaging->participation($request->user(), $conversation);
        $data = $request->validate(['before' => ['sometimes', 'integer', 'min:1'], 'after' => ['sometimes', 'integer', 'min:0']]);
        $query = $conversation->messages();
        if (isset($data['after'])) {
            $messages = $query->where('id', '>', $data['after'])->orderBy('id')->limit(self::PAGE + 1)->get();
            $more = $messages->count() > self::PAGE;
            $messages = $messages->take(self::PAGE);
        } else {
            $messages = $query->when(isset($data['before']), fn ($older) => $older->where('id', '<', $data['before']))
                ->orderByDesc('id')->limit(self::PAGE + 1)->get();
            $more = $messages->count() > self::PAGE;
            $messages = $messages->take(self::PAGE)->reverse()->values();
        }

        $cards = $this->attachments->cards($request->user(), $messages);

        return response()->json([
            'data' => $messages->map(fn (Message $message) => self::present($message, $cards[$message->id] ?? null))->values(),
            'meta' => ['has_more' => $more],
        ]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $mine = $this->messaging->participation($request->user(), $conversation);
        $data = $request->validate([
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:2000'],
            'attachment' => ['sometimes', 'array'],
            'attachment.type' => ['required_with:attachment', Rule::in(MessageAttachments::TYPES)],
            'attachment.id' => ['required_with:attachment', 'integer', 'min:1'],
            'attachment.kind' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        // Anime, personagem, resenha ou tier list: só o que quem envia consegue ver.
        $attachment = isset($data['attachment']) ? $this->attachments->prepare($request->user(), $data['attachment']) : [];
        $body = trim((string) ($data['body'] ?? ''));
        $message = $this->messaging->send($request->user(), $conversation, $mine, ['body' => $body === '' ? null : $body, ...$attachment]);
        $this->realtime->conversationChanged($conversation, 'sent', $request->user()->id, $message->id);
        // A mensagem já foi gravada: uma falha na fila não vira erro para quem enviou.
        rescue(fn () => $this->push->messageSent($message, $conversation));
        $cards = $this->attachments->cards($request->user(), [$message]);

        return response()->json(['data' => self::present($message, $cards[$message->id] ?? null)], 201);
    }

    /** Apagar: some para as duas pessoas e fica "Mensagem apagada". */
    public function destroy(Request $request, Message $message): JsonResponse
    {
        $this->messaging->participation($request->user(), $message->conversation);
        abort_unless($message->sender_id === $request->user()->id, 403);
        if ($message->deleted_at === null) {
            $message->forceFill(['deleted_at' => now(), 'body' => null, 'attachment_type' => null, 'attachment_id' => null, 'attachment_key' => null])->save();
            $this->realtime->conversationChanged($message->conversation, 'deleted', $request->user()->id, $message->id);
        }

        return response()->json(['data' => self::present($message)]);
    }

    /** Denúncia com cópia da mensagem e das 10 anteriores; a moderação não lê a conversa. */
    public function report(Request $request, Message $message): JsonResponse
    {
        $this->messaging->participation($request->user(), $message->conversation);
        abort_if($message->sender_id === $request->user()->id || $message->isGone(), 422, 'Esta mensagem não pode ser denunciada.');
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $context = Message::where('conversation_id', $message->conversation_id)->where('id', '<=', $message->id)
            ->orderByDesc('id')->limit(11)->with('sender:id,name')->get()->reverse()->values()
            ->map(fn (Message $item) => [
                'id' => $item->id, 'sender_id' => $item->sender_id, 'sender_name' => $item->sender?->name ?? 'Conta excluída',
                'body' => $item->isGone() ? null : $item->body, 'created_at' => $item->created_at?->toISOString(),
                'reported' => $item->id === $message->id,
            ])->all();
        $report = MessageReport::firstOrCreate(
            ['message_original_id' => $message->id, 'user_id' => $request->user()->id],
            ['message_id' => $message->id, 'reason' => $data['reason'], 'status' => 'open', 'context' => $context],
        );

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status]], 201);
    }

    public static function present(Message $message, ?array $attachment = null): array
    {
        $status = $message->deleted_at ? 'deleted' : ($message->hidden_at ? 'hidden' : 'sent');

        return [
            'id' => $message->id, 'conversation_id' => $message->conversation_id, 'sender_id' => $message->sender_id,
            'body' => $status === 'sent' ? $message->body : null, 'status' => $status,
            'attachment' => $status === 'sent' ? $attachment : null, 'created_at' => $message->created_at,
        ];
    }
}
