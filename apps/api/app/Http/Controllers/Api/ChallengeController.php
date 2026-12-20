<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveChallengeEntryRequest;
use App\Http\Requests\SuggestChallengeRequest;
use App\Http\Resources\ChallengeEntryResource;
use App\Http\Resources\ChallengeResource;
use App\Models\Challenge;
use App\Models\ChallengeEntry;
use App\Models\User;
use App\Services\AudienceAccess;
use App\Services\ChallengeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ChallengeController extends Controller
{
    /** Sugestões por pessoa a cada 24 horas. */
    private const DAILY_SUGGESTIONS = 3;

    public function __construct(private ChallengeService $challenges) {}

    /**
     * Desafios abertos e encerrados: destaques primeiro, depois os mais recentes.
     * `?status=active|closed`, `?participated=1` (só os que eu votei). Cada um traz os três
     * primeiros (`leaders`, nulo enquanto o leitor não pode ver o ranking) e quantas pessoas que
     * ele segue votaram (`following_votes`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:active,closed'],
            'participated' => ['sometimes', 'boolean'],
        ]);
        $viewer = $request->user();
        $query = $this->listing($viewer)->published()
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($request->boolean('participated'), fn (Builder $query) => $query->whereHas('entries', fn ($entries) => $entries->where('user_id', $viewer->id)))
            ->orderByDesc('featured')->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id');

        $page = $query->withCount(['entries as following_votes_count' => fn (Builder $entries) => AudienceAccess::constrain(
            $entries->whereHas('user', fn ($users) => $users->active())
                ->whereIn('challenge_entries.user_id', DB::table('follows')->where('follower_id', $viewer->id)->select('following_id')),
            $viewer, 'challenge_entries.visibility', 'challenge_entries.user_id',
        )])->paginate(24)->withQueryString();
        $this->challenges->leaders($page->getCollection(), $viewer);

        return ChallengeResource::collection($page);
    }

    /** Um desafio com o meu Top (se eu já votei). Sugestões só aparecem para quem sugeriu. */
    public function show(Request $request, Challenge $challenge): ChallengeResource
    {
        $viewer = $request->user();
        abort_unless(in_array($challenge->status, ['active', 'closed'], true) || $challenge->suggested_by === $viewer->id, 404);
        $challenge = $this->listing($viewer)->with('suggester')->findOrFail($challenge->id);
        $challenge->setRelation('viewerEntry', $this->entryOf($challenge, $viewer));

        return new ChallengeResource($challenge);
    }

    public function saveEntry(SaveChallengeEntryRequest $request, Challenge $challenge): JsonResponse
    {
        abort_unless($challenge->status === 'active', 404);
        $entry = $this->challenges->saveEntry($request->user(), $challenge, $request->validated());

        return (new ChallengeEntryResource($this->entryOf($challenge, $request->user())))
            ->response()->setStatusCode($entry->wasRecentlyCreated ? 201 : 200);
    }

    public function destroyEntry(Request $request, Challenge $challenge): JsonResponse
    {
        abort_unless($challenge->isOpen(), 422, 'Este desafio não está recebendo votos.');
        // Um a um, para o evento do feed sair junto (FeedEvents).
        ChallengeEntry::where('challenge_id', $challenge->id)->where('user_id', $request->user()->id)->get()->each->delete();

        return response()->json(['message' => 'Voto removido.']);
    }

    /** Ranking geral ou entre quem eu sigo (`?scope=following`), liberado depois de votar. */
    public function ranking(Request $request, Challenge $challenge): JsonResponse
    {
        abort_unless(in_array($challenge->status, ['active', 'closed'], true), 404);
        $data = $request->validate(['scope' => ['sometimes', 'in:all,following']]);
        abort_unless($this->challenges->canSeeRanking($challenge, $request->user()), 403, 'Vote para ver o ranking.');

        return response()->json(['data' => $this->challenges->ranking($challenge, $request->user(), ($data['scope'] ?? 'all') === 'following')]);
    }

    /** Os Tops de uma pessoa (os que o leitor pode ver), do mais recente ao mais antigo. */
    public function userEntries(Request $request, User $user): AnonymousResourceCollection
    {
        $entries = ChallengeEntry::visibleTo($request->user())->where('challenge_entries.user_id', $user->id)
            ->with(['challenge', 'picks.characters' => fn ($characters) => $characters->withImage()->withOrigin()])
            ->orderByDesc('challenge_entries.updated_at')->orderByDesc('challenge_entries.id')->paginate(24);

        return ChallengeEntryResource::collection($entries);
    }

    public function suggest(SuggestChallengeRequest $request): JsonResponse
    {
        $user = $request->user();
        $recent = Challenge::where('suggested_by', $user->id)->where('created_at', '>=', now()->subDay())->count();
        abort_if($recent >= self::DAILY_SUGGESTIONS, 429, 'Você já sugeriu '.self::DAILY_SUGGESTIONS.' desafios nas últimas 24 horas.');
        $challenge = Challenge::create([
            ...$request->validated(),
            'slug' => self::uniqueSlug($request->validated('title')),
            'status' => 'suggested',
            'suggested_by' => $user->id,
        ]);

        return (new ChallengeResource($challenge->load('suggester')))->response()->setStatusCode(201);
    }

    public static function uniqueSlug(string $title, ?int $ignore = null): string
    {
        $base = str($title)->slug()->limit(100, '')->value() ?: 'desafio';
        $slug = $base;
        for ($n = 2; Challenge::where('slug', $slug)->when($ignore, fn ($query) => $query->whereKeyNot($ignore))->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function listing(User $viewer): Builder
    {
        return Challenge::query()
            ->withCount(['entries' => fn ($entries) => $entries->whereHas('user', fn ($users) => $users->active())])
            ->withExists(['entries as viewer_participated' => fn ($entries) => $entries->where('user_id', $viewer->id)]);
    }

    private function entryOf(Challenge $challenge, User $viewer): ?ChallengeEntry
    {
        return ChallengeEntry::where('challenge_id', $challenge->id)->where('user_id', $viewer->id)
            ->with(['picks.characters' => fn ($characters) => $characters->withImage()->withOrigin()])->first();
    }
}
