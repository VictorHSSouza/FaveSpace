<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchCharacterRequest;
use App\Models\Character;
use App\Services\CharacterService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;

class CharacterController extends Controller
{
    public function __construct(private CharacterService $characterService) {}

    public function index(Request $request)
    {
        if (! $request->user()->can('character.view')) {
            return response()->json([
                'message' => 'You are not authorized to view characters.',
            ], 403);
        }

        $characters = Character::forActiveProvider()->paginate(25);

        return response()->json($characters);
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

        return response()->json(['data' => $character]);
    }

    public function import(Request $request)
    {
        if (! $request->user()->can('character.import')) {
            return response()->json([
                'message' => 'You are not authorized to import characters.',
            ], 403);
        }

        $externalId = (int) $request->input('external_id', $request->input('mal_id'));

        try {
            $importedCount = $this->characterService->importCharacters($externalId);
        } catch (ConnectionException) {
            return response()->json([
                'error' => 'Failed to connect to the character provider.',
            ], 503);
        }

        if ($importedCount === -1) {
            return response()->json([
                'error' => 'No characters found.',
            ], 404);
        }

        return response()->json([
            'message' => 'Characters imported successfully.',
            'count' => $importedCount,
        ]);
    }

    public function search(SearchCharacterRequest $request)
    {
        if (! $request->user()->can('character.view')) {
            return response()->json([
                'message' => 'You are not authorized to view characters.',
            ], 403);
        }

        $characters = Character::forActiveProvider()
            ->search($request->filters())
            ->paginate(25);

        if ($characters->isEmpty()) {
            return response()->json([
                'message' => 'No characters found.',
            ], 404);
        }

        return response()->json(['data' => $characters]);
    }
}
