<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchCharacterRequest;
use App\Http\Resources\CharacterResource;
use App\Models\Character;
use App\Services\CatalogSearch;
use Illuminate\Http\Request;

class CharacterController extends Controller
{
    public function index(SearchCharacterRequest $request)
    {
        if (! $request->user()->can('character.view')) {
            return response()->json([
                'message' => 'You are not authorized to view characters.',
            ], 403);
        }

        // Primeiro os 25 da página, depois os detalhes só deles: juntos, o banco calcularia imagem e
        // origem também dos que ficaram nas páginas anteriores.
        $characters = CatalogSearch::character($request->filters(), viewer: $request->user())->select('characters.id')->without('approvedDescriptions')
            ->paginate(25)->withQueryString();
        $ids = $characters->getCollection()->modelKeys();
        $characters->setCollection(Character::query()->withoutAdultOnly()->withImage()->withOrigin()->findMany($ids)
            ->sortBy(fn (Character $character) => array_search($character->id, $ids, true))->values());

        return CharacterResource::collection($characters);
    }

    public function show(Request $request, Character $character)
    {
        if (! $request->user()->can('character.view')) {
            return response()->json([
                'message' => 'You are not authorized to view characters.',
            ], 403);
        }

        if ($character->source !== config('services.anime.provider')) {
            abort(404);
        }

        return new CharacterResource(Character::withImage()->withOrigin()->findOrFail($character->id));
    }

    public function search(SearchCharacterRequest $request)
    {
        return $this->index($request);
    }
}
