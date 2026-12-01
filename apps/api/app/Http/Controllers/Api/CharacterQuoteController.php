<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterQuote;
use App\Services\QueryFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CharacterQuoteController extends Controller
{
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

    private function catalogQuery(Request $request): Builder
    {
        abort_unless($request->user()->can('character.view'), 403);

        $filters = $request->validate([
            'character_id' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'language' => ['sometimes', 'string', 'max:20'],
            'is_spoiler' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
        ]);

        $query = $this->availableQuotes()
            ->select(['id', 'character_id', 'text', 'language', 'is_spoiler', 'created_at', 'updated_at'])
            ->with(['character' => fn ($characters) => $characters->select('id', 'name', 'name_kanji')->withImage()->withOrigin()]);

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

    private function availableQuotes(): Builder
    {
        return CharacterQuote::whereHas('character', fn (Builder $characters) => $characters->forActiveProvider()->withoutAdultOnly());
    }

    public function index(Request $request, Character $character): JsonResponse
    {
        abort_unless($request->user()->can('character.view'), 403);
        Character::forActiveProvider()->withoutAdultOnly()->findOrFail($character->id);

        return response()->json($character->quotes()->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->can('character.quotes.manage'), 403);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json($this->availableQuotes()->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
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
        $data = $request->validate(['character_id' => [$quote ? 'sometimes' : 'required', 'integer', 'min:1'], 'text' => [$quote ? 'sometimes' : 'required', 'string', 'max:2000'], 'language' => ['sometimes', 'string', 'max:20'], 'is_spoiler' => ['sometimes', 'boolean']]);
        Character::forActiveProvider()->withoutAdultOnly()->findOrFail($data['character_id'] ?? $quote->character_id);
        if ($quote) {
            $quote->update($data);
        } else {
            $quote = CharacterQuote::create($data + ['language' => 'pt-BR', 'is_spoiler' => false]);
        }

        return response()->json(['data' => $quote], $quote->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, CharacterQuote $quote): JsonResponse
    {
        $this->authorizeAdmin($request);
        $quote->delete();

        return response()->json(['message' => 'Quote deleted.']);
    }
}
