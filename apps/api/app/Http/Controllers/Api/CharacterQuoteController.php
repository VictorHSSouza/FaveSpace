<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterQuote;
use App\Models\User;
use App\Notifications\QuoteReviewed;
use App\Services\Achievements;
use App\Services\QueryFilters;
use App\Services\QuoteImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CharacterQuoteController extends Controller
{
    /** Sugestões por pessoa a cada 24 horas. */
    private const DAILY_SUGGESTIONS = 5;

    public const MAX_IMPORT = 200;

    public function catalog(Request $request): JsonResponse
    {
        $query = $this->catalogQuery($request);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json($query->latest()->orderByDesc('id')->paginate(25)->withQueryString());
    }

    public function random(Request $request): JsonResponse
    {
        $quote = $this->catalogQuery($request)->inRandomOrder()->first();
        abort_if($quote === null, 404, 'No quote matches the filters.');

        return response()->json(['data' => $quote]);
    }

    /**
     * Citações mais curtidas: `period=week` conta só as curtidas dos últimos 7 dias.
     */
    public function ranking(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('character.view'), 403);
        $data = $request->validate([
            'period' => ['sometimes', 'in:week,all'],
            'limit' => ['sometimes', 'integer', 'between:1,50'],
        ]);
        $since = ($data['period'] ?? 'all') === 'week' ? now()->subDays(7) : null;
        $likes = fn (Builder $query) => $query->whereHas('user', fn (Builder $users) => $users->active())
            ->when($since, fn (Builder $recent) => $recent->where('quote_likes.created_at', '>=', $since));

        $quotes = $this->withDetails($this->availableQuotes(), $request)
            ->withCount(['likes as period_likes' => $likes])
            ->whereHas('likes', $likes)
            ->orderByDesc('period_likes')->orderByDesc('likes_count')->orderByDesc('id')
            ->limit($data['limit'] ?? 10)->get();

        return response()->json(['data' => $quotes]);
    }

    private function catalogQuery(Request $request): Builder
    {
        abort_unless($request->user()->can('character.view'), 403);

        $filters = $request->validate([
            'character_id' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'language' => ['sometimes', 'string', 'max:20'],
            'is_spoiler' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
        ]);

        $query = $this->withDetails($this->availableQuotes(), $request);

        foreach (['character_id', 'language'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['is_spoiler'])) {
            $query->where('is_spoiler', $request->boolean('is_spoiler'));
        }

        if (isset($filters['q'])) {
            QueryFilters::text($query, ['character_quotes.text'], $filters['q']);
        }

        return $query;
    }

    /** Colunas públicas, personagem com imagem e origem, quem sugeriu e as curtidas. */
    private function withDetails(Builder $query, Request $request): Builder
    {
        return $query
            ->select(['character_quotes.id', 'character_id', 'text', 'language', 'is_spoiler', 'submitted_by', 'character_quotes.created_at', 'character_quotes.updated_at'])
            ->with([
                'character' => fn ($characters) => $characters->select('id', 'name', 'name_kanji')->withImage()->withOrigin(),
                'submitter:id,name,username',
            ])
            ->withLikeState($request->user());
    }

    /** Citações de personagens válidos (provedor ativo, sem conteúdo adulto), em qualquer status. */
    private function quotesOfAvailableCharacters(): Builder
    {
        return CharacterQuote::whereHas('character', fn (Builder $characters) => $characters->forActiveProvider()->withoutAdultOnly());
    }

    private function availableQuotes(): Builder
    {
        return $this->quotesOfAvailableCharacters()->approved();
    }

    public function index(Request $request, Character $character): JsonResponse
    {
        abort_unless($request->user()->can('character.view'), 403);
        Character::forActiveProvider()->withoutAdultOnly()->findOrFail($character->id);

        return response()->json($character->quotes()->approved()->with('submitter:id,name,username')
            ->withLikeState($request->user())->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
    }

    /** Qualquer pessoa sugere uma citação; ela entra na fila da moderação. */
    public function suggest(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('character.view'), 403);
        $data = $request->validate([
            'character_id' => ['required', 'integer', 'min:1'],
            'text' => ['required', 'string', 'min:3', 'max:500'],
            'language' => ['sometimes', 'string', 'in:pt-BR,en,ja,es'],
            'is_spoiler' => ['sometimes', 'boolean'],
        ]);
        Character::forActiveProvider()->withoutAdultOnly()->findOrFail($data['character_id']);
        $user = $request->user();
        $recent = CharacterQuote::where('submitted_by', $user->id)->where('created_at', '>=', now()->subDay())->count();
        abort_if($recent >= self::DAILY_SUGGESTIONS, 429, 'Você já sugeriu '.self::DAILY_SUGGESTIONS.' citações nas últimas 24 horas.');
        $quote = CharacterQuote::create($data + [
            'language' => 'pt-BR', 'is_spoiler' => false, 'status' => 'pending', 'submitted_by' => $user->id,
        ]);

        return response()->json(['data' => $quote->load('character:id,name')], 201);
    }

    /** As citações que eu sugeri, com o status de cada uma. */
    public function mine(Request $request): JsonResponse
    {
        $quotes = CharacterQuote::where('submitted_by', $request->user()->id)
            ->with(['character' => fn ($characters) => $characters->select('id', 'name', 'name_kanji')->withImage()->withOrigin()])
            ->withLikeState($request->user())
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return response()->json($quotes);
    }

    public function like(Request $request, CharacterQuote $quote): JsonResponse
    {
        abort_unless($this->availableQuotes()->whereKey($quote->id)->exists(), 404);
        $quote->likes()->firstOrCreate(['user_id' => $request->user()->id]);

        return response()->json(['data' => ['likes_count' => $quote->likes()->count(), 'viewer_liked' => true]]);
    }

    public function unlike(Request $request, CharacterQuote $quote): JsonResponse
    {
        $quote->likes()->where('user_id', $request->user()->id)->delete();

        return response()->json(['data' => ['likes_count' => $quote->likes()->count(), 'viewer_liked' => false]]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->can('character.quotes.manage'), 403);
    }

    /** Moderação: todas as citações, filtráveis por `status` (a fila é `status=pending`). */
    public function adminIndex(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['status' => ['sometimes', Rule::in(CharacterQuote::STATUSES)]]);

        return response()->json($this->quotesOfAvailableCharacters()
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->with([
                'character' => fn ($characters) => $characters->select('id', 'name', 'name_kanji')->withImage()->withOrigin(),
                'submitter:id,name,username',
            ])
            ->withLikeState($request->user())
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString());
    }

    /** Moderação: importação em lote (prévia com `dry_run` e confirmação), até 200 por vez. */
    public function import(Request $request, QuoteImporter $importer): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'dry_run' => ['required', 'boolean'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_IMPORT],
        ]);

        return response()->json(['data' => $importer->import($data['items'], (bool) $data['dry_run'])]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request);
    }

    public function update(Request $request, CharacterQuote $quote): JsonResponse
    {
        return $this->save($request, $quote);
    }

    private function save(Request $request, ?CharacterQuote $quote = null): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'character_id' => [$quote ? 'sometimes' : 'required', 'integer', 'min:1'],
            'text' => [$quote ? 'sometimes' : 'required', 'string', 'max:2000'],
            'language' => ['sometimes', 'string', 'max:20'],
            'is_spoiler' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(CharacterQuote::STATUSES)],
        ]);
        Character::forActiveProvider()->withoutAdultOnly()->findOrFail($data['character_id'] ?? $quote->character_id);
        if (isset($data['status']) && $data['status'] !== $quote?->status) {
            $data['reviewed_at'] = now();
        }
        if ($quote) {
            $previous = $quote->status;
            $quote->update($data);
            if ($quote->wasChanged('status') && $quote->status === 'approved' && $quote->submitted_by !== null) {
                app(Achievements::class)->check($quote->submitted_by, 'quotes');
            }
            $this->answerSuggestion($quote, $previous);
        } else {
            $quote = CharacterQuote::create($data + ['language' => 'pt-BR', 'is_spoiler' => false, 'status' => 'approved']);
        }

        return response()->json(['data' => $quote], $quote->wasRecentlyCreated ? 201 : 200);
    }

    /** Avisa quem sugeriu quando a moderação aprova ou recusa. Uma recusada ainda pode ser aprovada depois. */
    private function answerSuggestion(CharacterQuote $quote, string $previous): void
    {
        $action = match (true) {
            $quote->status === 'approved' && in_array($previous, ['pending', 'rejected'], true) => 'approved',
            $quote->status === 'rejected' && $previous === 'pending' => 'rejected',
            default => null,
        };
        $author = $action && $quote->submitted_by ? User::query()->active()->find($quote->submitted_by) : null;
        $author?->notify(new QuoteReviewed($action, $quote->id));
    }

    public function destroy(Request $request, CharacterQuote $quote): JsonResponse
    {
        $this->authorizeAdmin($request);
        $quote->delete();

        return response()->json(['message' => 'Quote deleted.']);
    }
}
