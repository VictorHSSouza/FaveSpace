<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchCharacterRequest;
use App\Http\Resources\CharacterResource;
use App\Models\Character;
use Illuminate\Http\Request;

class CharacterController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()->can('character.view')) {
            return response()->json([
                'message' => 'You are not authorized to view characters.',
            ], 403);
        }

        $characters = Character::forActiveProvider()->withoutAdultOnly()->paginate(25);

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

        return new CharacterResource($character);
    }

    public function search(SearchCharacterRequest $request)
    {
        if (! $request->user()->can('character.view')) {
            return response()->json([
                'message' => 'You are not authorized to view characters.',
            ], 403);
        }

        $characters = Character::forActiveProvider()
            ->withoutAdultOnly()
            ->search($request->filters())
            ->paginate(25);

        return CharacterResource::collection($characters);
    }
}
