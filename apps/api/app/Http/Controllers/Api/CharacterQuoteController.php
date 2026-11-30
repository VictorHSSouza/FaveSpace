<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterQuote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CharacterQuoteController extends Controller
{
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

        return response()->json(CharacterQuote::whereHas('character', fn ($c) => $c->forActiveProvider()->withoutAdultOnly())->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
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
