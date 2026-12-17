<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversationController extends Controller
{
    public function __construct(private Messaging $messaging, private Realtime $realtime) {}

    /** Conversas (`inbox`) ou Solicitações (`requests`), da mais recente para a mais antiga. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['folder' => ['sometimes', 'in:inbox,requests'], 'cursor' => ['sometimes', 'nullable', 'string', 'max:200']]);
        $viewer = $request->user();
        $state = ($data['folder'] ?? 'inbox') === 'requests' ? ConversationParticipant::REQUEST : ConversationParticipant::ACTIVE;
        $page = $this->messaging->visible($viewer)
            ->whereHas('participants', fn ($mine) => $mine->where('user_id', $viewer->id)->where('state', $state))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->cursorPaginate(20, ['*'], 'cursor', $data['cursor'] ?? null);

        return response()->json([
            'data' => $this->present($viewer, collect($page->items())),
            'meta' => ['next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }

    /** Abre (ou cria) a conversa com uma pessoa. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1']]);
        $recipient = User::findOrFail($data['user_id']);
        $conversation = $this->messaging->open($request->user(), $recipient);

        return response()->json(['data' => $this->present($request->user(), collect([$conversation]))[0]], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->messaging->participation($request->user(), $conversation);

        return response()->json(['data' => $this->present($request->user(), collect([$conversation]))[0]]);
    }

    public function accept(Request $request, Conversation $conversation): JsonResponse
    {
        return $this->decide($request, $conversation, ConversationParticipant::ACTIVE);
    }

    /** Recusar esconde a solicitação, sem avisar quem escreveu. */
    public function decline(Request $request, Conversation $conversation): JsonResponse
    {
        return $this->decide($request, $conversation, ConversationParticipant::DECLINED);
    }

    /** Marca como lida até a mensagem dada (ou a última); a outra pessoa vê "Visto". */
    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $mine = $this->messaging->participation($request->user(), $conversation);
        $data = $request->validate(['message_id' => ['sometimes', 'integer', 'min:1']]);
        $last = $conversation->messages()->when(isset($data['message_id']), fn ($query) => $query->where('id', '<=', $data['message_id']))->max('id');
        if ($last && $last > (int) $mine->last_read_message_id) {
            $mine->forceFill(['last_read_message_id' => $last])->save();
            $this->realtime->conversationChanged($conversation, 'read', $request->user()->id, $last);
        }

        return response()->json(['data' => ['last_read_message_id' => $mine->last_read_message_id]]);
    }

    /** Para o menu: conversas com mensagem não lida e solicitações à espera. */
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->messaging->unread($request->user())]);
    }

    private function decide(Request $request, Conversation $conversation, string $state): JsonResponse
    {
        $mine = $this->messaging->participation($request->user(), $conversation);
        abort_unless($mine->state === ConversationParticipant::REQUEST, 422, 'Esta conversa não é uma solicitação.');
        $mine->forceFill(['state' => $state])->save();
        // Recusar não avisa quem escreveu.
        if ($state === ConversationParticipant::ACTIVE) {
            $this->realtime->conversationChanged($conversation, 'accepted', $request->user()->id);
        }

        return response()->json(['data' => $this->present($request->user(), collect([$conversation->fresh()]))[0]]);
    }

    /** @param  Collection<int, Conversation>  $conversations */
    private function present(User $viewer, Collection $conversations): array
    {
        if ($conversations->isEmpty()) {
            return [];
        }
        $ids = $conversations->pluck('id');
        $participants = ConversationParticipant::whereIn('conversation_id', $ids)->get()->groupBy('conversation_id');
        $others = User::whereIn('id', $conversations->map(fn (Conversation $conversation) => $conversation->otherUserId($viewer->id))->filter())
            ->get(['id', 'name', 'username', 'avatar', 'suspended_at', 'deletion_requested_at'])->keyBy('id');
        $last = Message::whereIn('id', Message::whereIn('conversation_id', $ids)->groupBy('conversation_id')->selectRaw('MAX(id)'))->get()->keyBy('conversation_id');
        $unread = DB::table('messages')
            ->join('conversation_participants as mine', fn ($join) => $join->on('mine.conversation_id', '=', 'messages.conversation_id')->where('mine.user_id', $viewer->id))
            ->whereIn('messages.conversation_id', $ids)->where('messages.sender_id', '<>', $viewer->id)
            ->whereRaw('messages.id > COALESCE(mine.last_read_message_id, 0)')
            ->whereNull('messages.deleted_at')->whereNull('messages.hidden_at')
            ->groupBy('messages.conversation_id')->selectRaw('messages.conversation_id AS id, COUNT(*) AS n')->pluck('n', 'id');
        $blockedByMe = DB::table('user_blocks')->where('blocker_id', $viewer->id)->pluck('blocked_id')->flip();

        return $conversations->map(function (Conversation $conversation) use ($viewer, $participants, $others, $last, $unread, $blockedByMe) {
            $otherId = $conversation->otherUserId($viewer->id);
            $mine = $participants[$conversation->id]->firstWhere('user_id', $viewer->id);
            $theirs = $participants[$conversation->id]->firstWhere('user_id', $otherId);
            $message = $last[$conversation->id] ?? null;
            $other = $otherId ? ($others[$otherId] ?? null) : null;
            // Conta apagada, ou com exclusão pedida: só "Conta excluída", sem nome, foto ou perfil.
            $deleted = $other === null || $other->isPendingDeletion();
            $blocker = $mine ? $this->messaging->sendBlocker($viewer, $conversation, $mine) : null;

            return [
                'id' => $conversation->id,
                'other' => $deleted
                    ? ['id' => null, 'name' => 'Conta excluída', 'username' => null, 'avatar' => null, 'deleted' => true]
                    : ['id' => $other->id, 'name' => $other->name, 'username' => $other->username, 'avatar' => $other->avatar, 'deleted' => false],
                'state' => $mine?->state,
                'blocked' => $otherId !== null && isset($blockedByMe[$otherId]),
                'can_send' => $blocker === null,
                'send_blocker' => $blocker,
                'unread_count' => (int) ($unread[$conversation->id] ?? 0),
                // "Visto": até onde a outra pessoa já leu.
                'other_last_read_message_id' => $theirs?->last_read_message_id,
                'last_message' => $message ? [
                    'id' => $message->id, 'sender_id' => $message->sender_id, 'created_at' => $message->created_at,
                    'preview' => $message->isGone() ? null : Str::limit((string) $message->body, 80),
                    'attachment_type' => $message->isGone() ? null : $message->attachment_type,
                    'status' => $message->deleted_at ? 'deleted' : ($message->hidden_at ? 'hidden' : 'sent'),
                ] : null,
                'last_message_at' => $conversation->last_message_at,
            ];
        })->values()->all();
    }
}
