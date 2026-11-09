<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ModerationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);

        return response()->json(ContentReport::with(['franchiseListReview', 'animeListReview', 'reviewComment'])->orderByDesc('id')->paginate(25));
    }

    public function update(Request $request, ContentReport $report): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['resolved', 'dismissed'])], 'action' => ['sometimes', Rule::in(['hide', 'none'])]]);
        DB::transaction(function () use ($request, $report, $data): void {
            if (($data['action'] ?? 'none') === 'hide') {
                abort_unless($data['status'] === 'resolved' && $report->target, 422);
                $report->target->forceFill(['hidden_at' => now()])->save();
            }
            $report->forceFill(['status' => $data['status'], 'moderator_id' => $request->user()->id, 'resolved_at' => now()])->save();
        });

        return response()->json(['data' => $report->fresh()]);
    }
}
