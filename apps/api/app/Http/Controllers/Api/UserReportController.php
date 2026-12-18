<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModerationEvent;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserReport;
use App\Services\Avatars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Denúncia de perfil (foto, nome ou bio) e o que a moderação faz com ela. */
class UserReportController extends Controller
{
    public function __construct(private Avatars $avatars) {}

    public function store(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        abort_if($user->id === $viewer->id, 422, 'You cannot report yourself.');
        // Quem foi bloqueado ou a conta suspensa: o perfil não existe para quem denuncia.
        abort_if($user->suspended_at !== null || UserBlock::where('blocker_id', $user->id)->where('blocked_id', $viewer->id)->exists(), 404);
        $data = $request->validate([
            'category' => ['required', Rule::in(UserReport::CATEGORIES)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $report = UserReport::firstOrCreate(
            ['reported_user_id' => $user->id, 'user_id' => $viewer->id],
            [
                'category' => $data['category'], 'reason' => $data['reason'] ?? null, 'status' => 'open',
                'snapshot' => ['name' => $user->name, 'username' => $user->username, 'bio' => $user->bio, 'avatar' => $user->avatar],
            ],
        );

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status]], 201);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'closed'])]]);

        return response()->json(UserReport::with(['user:id,name,username', 'reportedUser:id,name,username,avatar,bio,suspended_at'])
            ->when(($data['status'] ?? null) === 'open', fn ($query) => $query->where('status', 'open'))
            ->when(($data['status'] ?? null) === 'closed', fn ($query) => $query->where('status', '<>', 'open'))
            ->orderByDesc('id')->paginate(25));
    }

    /** Resolver ou dispensar; ao resolver, pode tirar a foto ou apagar a bio do perfil. */
    public function update(Request $request, UserReport $report): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed'])],
            'action' => ['sometimes', Rule::in(['none', 'remove_photo', 'clear_bio'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $action = $data['action'] ?? 'none';
        abort_if($action !== 'none' && $data['status'] !== 'resolved', 422);

        DB::transaction(function () use ($request, $report, $data, $action): void {
            $current = UserReport::lockForUpdate()->findOrFail($report->id);
            $target = User::lockForUpdate()->find($current->reported_user_id);
            $before = ['status' => $current->status, 'avatar' => $target?->avatar !== null, 'bio' => $target?->bio];
            $changed = false;
            if ($target && $action === 'remove_photo' && $target->avatar !== null) {
                $this->avatars->remove($target);
                $changed = true;
            }
            if ($target && $action === 'clear_bio' && $target->bio !== null) {
                $target->forceFill(['bio' => null])->save();
                $changed = true;
            }
            $changedStatus = $current->status !== $data['status'];
            if (! $changedStatus && ! $changed) {
                return;
            }
            $current->forceFill(['status' => $data['status'], 'moderator_id' => $request->user()->id, 'resolved_at' => now()])->save();
            $after = ['status' => $current->status, 'avatar' => $target?->avatar !== null, 'bio' => $target?->bio];
            if ($changedStatus) {
                ModerationEvent::record($request->user(), 'report_'.$data['status'], $data['reason'], 'user_report', $current->id, $before, $after, $current->reported_user_id);
            }
            if ($changed) {
                ModerationEvent::record($request->user(), 'content_hidden', $data['reason'], $action === 'remove_photo' ? 'user_avatar' : 'user_bio', $current->reported_user_id, $before, $after, $current->reported_user_id);
            }
        });

        return response()->json(['data' => $report->fresh(['user:id,name,username', 'reportedUser:id,name,username,avatar,bio,suspended_at'])]);
    }

    /** Denúncias abertas, para o contador do menu de administração. */
    public function open(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('users.manage'), 403);

        return response()->json(['data' => [
            'content' => DB::table('content_reports')->where('status', 'open')->count(),
            'messages' => DB::table('message_reports')->where('status', 'open')->count(),
            'profiles' => UserReport::where('status', 'open')->count(),
        ]]);
    }
}
