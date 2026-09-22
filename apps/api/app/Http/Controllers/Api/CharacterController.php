<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Services\CharacterService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;

class CharacterController extends Controller
{
    public function __construct(private CharacterService $characterService) {}

    public function index()
    {
        $characters = Character::all();
        return response()->json(['data' => $characters]);
    }

    public function show(Character $character)
    {
        return response()->json(['data' => $character]);
    }

    public function import(Request $request)
    {
        $malId = $request->input('mal_id');

        try {
            $importedCount = $this->characterService->importCharacters($malId);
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

    public function search(Request $request)
    {
        $query = $request->input('q');
        $characters = Character::where('name', 'like', "%{$query}%")->get();

        if ($characters->isEmpty()) {
            return response()->json([
                'message' => 'No characters found.',
            ], 404);
        }

        return response()->json(['data' => $characters]);
    }
}
