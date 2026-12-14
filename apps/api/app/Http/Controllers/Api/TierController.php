<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TierTemplate;
use App\Models\User;
use App\Services\ContentVisibility;
use App\Services\TierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class TierController extends Controller
{
    /** Regras da escala; a cor de cada tier entra em rules(), com a paleta do serviço. */
    private const SCALE_RULES = [
        'expected_revision' => ['required', 'integer', 'min:1'],
        'tiers' => ['required', 'array', 'min:1', 'max:30'],
        'release_pinned' => ['sometimes', 'boolean'],
        'tiers.*.id' => ['sometimes', 'integer', 'min:1'],
        'tiers.*.name' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
        'tiers.*.minimum_score' => ['required', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
    ];

    private const SCALE_MESSAGES = [
        'expected_revision.*' => 'Recarregue a escala antes de salvar.',
        'tiers.required' => 'A escala precisa de pelo menos um tier.',
        'tiers.array' => 'A escala precisa de pelo menos um tier.',
        'tiers.min' => 'A escala precisa de pelo menos um tier.',
        'tiers.max' => 'A escala pode ter no máximo 30 tiers.',
        'tiers.*.id.*' => 'Algum tier enviado não pertence a esta escala. Recarregue a página.',
        'tiers.*.name.required' => 'Dê um nome a cada tier.',
        'tiers.*.name.string' => 'Dê um nome a cada tier.',
        'tiers.*.name.max' => 'O nome de um tier pode ter até 50 caracteres.',
        'tiers.*.name.distinct' => 'Cada tier precisa de um nome diferente.',
        'tiers.*.minimum_score.required' => 'Informe a nota mínima de cada tier.',
        'tiers.*.minimum_score.decimal' => 'Use no máximo uma casa decimal na nota mínima.',
        'tiers.*.minimum_score.*' => 'A nota mínima vai de 0 a 10.',
        'tiers.*.color.*' => 'Escolha uma cor da paleta ou uma cor no formato #rrggbb.',
    ];

    public function show(Request $request, string $category): JsonResponse
    {
        return DB::transaction(function () use ($request, $category) {
            ContentVisibility::lockOwner($request->user()->id);

            return response()->json(['data' => TierService::ensure($request->user()->id, $category)->load('tiers')]);
        });
    }

    /** Os tiers de outra pessoa, para copiar como modelo; só quem pode ver o conteúdo do perfil. */
    public function userTiers(Request $request, User $user, string $category): JsonResponse
    {
        $viewer = $request->user();
        abort_if($user->suspended_at !== null || $viewer->hasBlockedInteractionWith($user->id), 404);
        abort_unless((bool) User::withAudienceState($viewer)->whereKey($user->id)->value('viewer_can_view_content'), 404);

        return response()->json(['data' => TierService::scaleOf($user, $category)]);
    }

    private static function rules(): array
    {
        return self::SCALE_RULES + ['tiers.*.color' => ['sometimes', 'nullable', 'string', 'regex:'.TierService::colorPattern()]];
    }

    public function update(Request $request, string $category): JsonResponse
    {
        $data = $request->validate(self::rules(), self::SCALE_MESSAGES);

        return response()->json(['data' => TierService::replace($request->user(), $category, $data)]);
    }

    public function templates(Request $request): JsonResponse
    {
        return response()->json(['data' => TierTemplate::where('user_id', $request->user()->id)->orderBy('id')->get()]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['name' => ['required', 'string', 'max:50']] + Arr::except(self::rules(), ['expected_revision', 'release_pinned', 'tiers.*.id']),
            ['name.max' => 'O nome do modelo pode ter até 50 caracteres.', 'name.*' => 'Dê um nome ao modelo.'] + self::SCALE_MESSAGES,
        );
        $template = TierService::saveTemplate($request->user(), $data);

        return response()->json(['data' => $template], $template->wasRecentlyCreated ? 201 : 200);
    }

    public function destroyTemplate(Request $request, int $template): JsonResponse
    {
        TierTemplate::where('user_id', $request->user()->id)->findOrFail($template)->delete();

        return response()->json(['message' => 'Modelo apagado.']);
    }

    /** Volta um tier à ordem padrão: maior nota primeiro. */
    public function resetOrder(Request $request, string $category, int $tier): JsonResponse
    {
        return response()->json(['data' => TierService::resetOrder($request->user(), $category, $tier)]);
    }

    public function position(Request $request, string $category, int $entry): JsonResponse
    {
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'before_id' => ['present', 'nullable', 'integer', 'min:1'], 'tier_id' => ['sometimes', 'integer', 'min:1'], 'tier_mode' => ['sometimes', 'in:automatic', 'prohibits:tier_id']]);

        return response()->json(['data' => TierService::position($request->user(), $category, $entry, $data)]);
    }
}
