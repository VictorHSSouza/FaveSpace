<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveChallengeRequest;
use App\Http\Resources\ChallengeResource;
use App\Models\Challenge;
use App\Services\ChallengeNotices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Desafios na moderação: fila de sugestões, criar, editar, aprovar, encerrar e apagar. */
class ChallengeModerationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['status' => ['sometimes', 'in:'.implode(',', Challenge::STATUSES)]]);
        $challenges = Challenge::query()->with('suggester')->withCount('entries')
            ->when($data['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'suggested' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return ChallengeResource::collection($challenges);
    }

    public function store(SaveChallengeRequest $request): JsonResponse
    {
        $challenge = Challenge::create([
            'status' => 'active',
            ...$request->validated(),
            'slug' => ChallengeController::uniqueSlug($request->validated('title')),
            'created_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return (new ChallengeResource($challenge->loadCount('entries')))->response()->setStatusCode(201);
    }

    public function update(SaveChallengeRequest $request, ChallengeNotices $notices, int $challenge): ChallengeResource
    {
        $model = Challenge::findOrFail($challenge);
        $data = $request->validated();
        // O tamanho do grupo não muda depois que alguém votou: os Tops existentes ficariam inválidos.
        if (isset($data['group_size']) && $data['group_size'] !== $model->group_size && $model->entries()->exists()) {
            abort(422, 'Não dá para mudar o tamanho do grupo depois que alguém votou.');
        }
        if (isset($data['title']) && $model->status === 'suggested') {
            $data['slug'] = ChallengeController::uniqueSlug($data['title'], $model->id);
        }
        if (isset($data['status']) && $data['status'] !== $model->status) {
            $data['reviewed_at'] = now();
        }
        // O motivo só vale para a recusa: aprovar depois apaga o que ficou.
        if (($data['status'] ?? $model->status) !== 'rejected') {
            unset($data['rejection_reason']);
            if ($model->rejection_reason !== null) {
                $data['rejection_reason'] = null;
            }
        } elseif (array_key_exists('rejection_reason', $data)) {
            $data['rejection_reason'] = trim((string) $data['rejection_reason']) ?: null;
        }
        $previous = $model->status;
        $model->update($data);
        $notices->reviewed($model, $previous);

        return new ChallengeResource($model->load('suggester')->loadCount('entries'));
    }

    public function destroy(Request $request, int $challenge): JsonResponse
    {
        $this->authorizeAdmin($request);
        Challenge::findOrFail($challenge)->delete();

        return response()->json(['message' => 'Desafio apagado.']);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->can('challenges.manage'), 403);
    }
}
