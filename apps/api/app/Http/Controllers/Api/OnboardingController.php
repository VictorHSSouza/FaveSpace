<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Franchise;
use App\Models\User;
use App\Services\FollowService;
use App\Services\FranchiseListService;
use App\Services\ProfilePrivacyService;
use App\Services\Recommendations;
use App\Visibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Primeiro acesso: escolher animes (com nota opcional), seguir pessoas, dizer quem vê o que salva e marcar como concluído. Funciona antes de
 * confirmar o e-mail só enquanto o primeiro acesso não terminou; depois vale a regra de sempre.
 */
class OnboardingController extends Controller
{
    private const MAX_ITEMS = 20;

    private const MAX_FOLLOWS = 10;

    public function picks(Request $request, Recommendations $recommendations): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);

        return response()->json(['data' => $recommendations->starterPicks($request->user())]);
    }

    public function store(Request $request, FranchiseListService $lists, FollowService $follows, ProfilePrivacyService $privacy): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('anime.view'), 403);
        abort_if($user->onboarded_at !== null && ! $user->hasVerifiedEmail(), 403, 'Confirme seu e-mail para adicionar animes.');
        $data = $request->validate([
            'items' => ['sometimes', 'array', 'max:'.self::MAX_ITEMS],
            'items.*.franchise_id' => ['required', 'integer', 'distinct', Rule::exists('franchises', 'id')->where('listed', true)->where('source', config('services.anime.provider'))],
            'items.*.score' => ['nullable', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
            'follow_ids' => ['sometimes', 'array', 'max:'.self::MAX_FOLLOWS],
            'follow_ids.*' => ['integer', 'distinct', Rule::notIn([$user->id]), Rule::exists('users', 'id')->whereNull('suspended_at')],
            'default_visibility' => ['sometimes', Rule::enum(Visibility::class)],
            'complete' => ['sometimes', 'boolean'],
        ]);
        // Antes dos animes, para já nascerem com a escolha.
        if (isset($data['default_visibility'])) {
            $user->default_visibility = $privacy->updateSettings($user, ['default_visibility' => $data['default_visibility']])->default_visibility;
            $user->syncOriginalAttribute('default_visibility');
        }

        $owned = $user->franchiseLists()->pluck('franchise_id')->all();
        $added = 0;
        foreach ($data['items'] ?? [] as $item) {
            if (in_array($item['franchise_id'], $owned, true) || ! Franchise::query()->withoutHentai()->whereKey($item['franchise_id'])->exists()) {
                continue;
            }
            $lists->create(['franchise_id' => $item['franchise_id'], 'score' => $item['score'] ?? null], $user->id);
            $added++;
        }
        foreach (User::query()->whereKey($data['follow_ids'] ?? [])->whereNotIn('id', $user->blockedUserIds())->get() as $target) {
            $follows->follow($user, $target);
        }
        if ($data['complete'] ?? false) {
            $user->forceFill(['onboarded_at' => $user->onboarded_at ?? now()])->save();
        }

        return response()->json(['data' => ['added' => $added, 'onboarded_at' => $user->onboarded_at?->toISOString(), 'default_visibility' => $user->default_visibility]]);
    }
}
