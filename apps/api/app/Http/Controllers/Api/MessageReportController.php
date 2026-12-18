<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\ModerationEvent;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Denúncias de mensagem privada: a moderação vê só a cópia guardada na denúncia. */
class MessageReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'closed'])]]);

        return response()->json(MessageReport::with('user:id,name')
            ->when(($data['status'] ?? null) === 'open', fn ($query) => $query->where('status', 'open'))
            ->when(($data['status'] ?? null) === 'closed', fn ($query) => $query->where('status', '<>', 'open'))
            ->orderByDesc('id')->paginate(25));
    }

    public function update(Request $request, MessageReport $report, Realtime $realtime): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed'])],
            'action' => ['sometimes', Rule::in(['hide', 'none'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $hiddenMessage = DB::transaction(function () use ($request, $report, $data): ?Message {
            $current = MessageReport::lockForUpdate()->findOrFail($report->id);
            $message = $current->message_id ? Message::lockForUpdate()->find($current->message_id) : null;
            $before = ['status' => $current->status, 'hidden_at' => $message?->hidden_at?->toISOString()];
            $hidden = false;
            if (($data['action'] ?? 'none') === 'hide') {
                abort_unless($data['status'] === 'resolved' && $message, 422);
                if ($message->hidden_at === null) {
                    $message->forceFill(['hidden_at' => now()])->save();
                    $hidden = true;
                }
            }
            $changed = $current->status !== $data['status'];
            if (! $changed && ! $hidden) {
                return null;
            }
            $current->forceFill(['status' => $data['status'], 'moderator_id' => $request->user()->id, 'resolved_at' => now()])->save();
            $after = ['status' => $current->status, 'hidden_at' => $message?->hidden_at?->toISOString()];
            if ($changed) {
                ModerationEvent::record($request->user(), 'report_'.$data['status'], $data['reason'], 'message_report', $current->id, $before, $after, $message?->sender_id);
            }
            if ($hidden) {
                ModerationEvent::record($request->user(), 'content_hidden', $data['reason'], 'message', $current->message_original_id, $before, $after, $message->sender_id);
            }

            return $hidden ? $message : null;
        });
        if ($hiddenMessage) {
            $realtime->conversationChanged($hiddenMessage->conversation, 'hidden', $request->user()->id, $hiddenMessage->id);
        }

        return response()->json(['data' => $report->fresh()]);
    }
}
