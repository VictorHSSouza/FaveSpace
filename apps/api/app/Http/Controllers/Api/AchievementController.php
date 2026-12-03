<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Achievements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AchievementController extends Controller
{
    public function __construct(private Achievements $achievements) {}

    /**
     * Conquistas de um perfil: ganhas e a ganhar, com o progresso. Para quem não pode ver o
     * conteúdo do perfil (privado sem seguir), só as ganhas.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        abort_if($user->suspended_at !== null || $viewer->hasBlockedInteractionWith($user->id), 404);
        $canView = (bool) User::withAudienceState($viewer)->whereKey($user->id)->value('viewer_can_view_content');
        $items = collect($this->achievements->sync($user))
            ->map(fn (array $item) => collect($item)->except('seen_at')->all());
        if (! $canView) {
            $items = $items->whereNotNull('earned_at')->map(fn (array $item) => collect($item)->except('progress')->all());
        }

        return response()->json(['data' => $items->values()->all(), 'meta' => [
            'earned' => $items->whereNotNull('earned_at')->count(),
            'total' => count(Achievements::CATALOG),
        ]]);
    }

    /** Conquistas que acabei de ganhar e ainda não vi: o app mostra o aviso e marca como vistas. */
    public function unseen(Request $request): JsonResponse
    {
        $user = $request->user();
        $unseen = collect($this->achievements->sync($user))
            ->filter(fn (array $item) => $item['earned_at'] !== null && $item['seen_at'] === null)
            ->map(fn (array $item) => collect($item)->only(['key', 'name', 'description', 'icon', 'earned_at'])->all())
            ->values();
        if ($unseen->isNotEmpty()) {
            DB::table('user_achievements')->where('user_id', $user->id)->whereIn('key', $unseen->pluck('key'))->update(['seen_at' => now()]);
        }

        return response()->json(['data' => $unseen->all()]);
    }
}
