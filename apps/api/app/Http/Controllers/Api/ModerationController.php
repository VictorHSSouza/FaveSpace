<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use App\Models\ModerationEvent;
use App\Models\ReviewComment;
use App\Services\ReviewAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ModerationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'closed'])]]);

        return response()->json(ContentReport::with(['characterListReview', 'franchiseListReview', 'animeListReview', 'reviewComment', 'user:id,name,username'])
            ->when(($data['status'] ?? null) === 'open', fn ($query) => $query->where('status', 'open'))
            ->when(($data['status'] ?? null) === 'closed', fn ($query) => $query->where('status', '<>', 'open'))
            ->orderByDesc('id')->paginate(25));
    }

    public function events(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate([
            'user_id' => ['sometimes', 'integer', 'min:1'], 'report_id' => ['sometimes', 'integer', 'min:1'],
            'action' => ['sometimes', Rule::in(['user_suspended', 'user_reactivated', 'report_resolved', 'report_dismissed', 'content_hidden', 'role_granted', 'role_revoked'])],
        ]);
        $query = ModerationEvent::query();
        foreach (['user_id' => 'user_original_id', 'report_id' => 'report_original_id', 'action' => 'action'] as $input => $column) {
            if (isset($data[$input])) {
                $query->where($column, $data[$input]);
            }
        }

        return response()->json($query->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
    }

    public function update(Request $request, ContentReport $report): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        if (is_string($request->input('reason'))) {
            $request->merge(['reason' => trim($request->input('reason'))]);
        }
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed'])],
            'action' => ['sometimes', Rule::in(['hide', 'none'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $report, $data): void {
            $current = ContentReport::lockForUpdate()->findOrFail($report->id);
            $target = $current->resolvedTarget();
            if ($target) {
                $target = $target->newQuery()->lockForUpdate()->find($target->id);
            }
            $userId = $target instanceof ReviewComment ? $target->user_id
                : ($target ? app(ReviewAccessService::class)->ownerList($target)?->user_id : null);
            $before = ['status' => $current->status, 'hidden_at' => $target?->hidden_at?->toISOString()];
            $hidden = false;
            if (($data['action'] ?? 'none') === 'hide') {
                abort_unless($data['status'] === 'resolved' && $target, 422);
                if ($target->hidden_at === null) {
                    $target->forceFill(['hidden_at' => now()])->save();
                    $hidden = true;
                }
            }
            $changedStatus = $current->status !== $data['status'];
            if (! $changedStatus && ! $hidden) {
                return;
            }
            $current->forceFill(['status' => $data['status'], 'moderator_id' => $request->user()->id, 'resolved_at' => now()])->save();
            $after = ['status' => $current->status, 'hidden_at' => $target?->hidden_at?->toISOString()];
            if ($changedStatus) {
                ModerationEvent::record($request->user(), 'report_'.$data['status'], $data['reason'], 'content_report', $current->id, $before, $after, $userId, $current->id);
            }
            if ($hidden) {
                ModerationEvent::record($request->user(), 'content_hidden', $data['reason'], $current->original_target_type, $current->original_target_id, $before, $after, $userId, $current->id);
            }
        });

        return response()->json(['data' => $report->fresh()]);
    }
}
