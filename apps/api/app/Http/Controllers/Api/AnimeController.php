<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Anime;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AnimeController extends Controller
{
    public function __construct(private \App\Services\AnimeService $animeService) {}

    public function index()
    {
        $animes = Anime::all();
        return response()->json(['data' => $animes]);
    }

    public function show(Anime $anime)
    {
        return response()->json(['data' => $anime]);
    }

    public function importPage(Request $request)
    {
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);

        try {
            $importedCount = $this->animeService->importPageAnime($page, $limit);
        } catch (ConnectionException) {
            return response()->json([
                'error' => 'Failed to connect to the anime provider.',
            ], 503);
        }

        if ($importedCount === -1) {
            return response()->json([
                'message' => 'No more animes to import.',
            ], 200);
        }

        return response()->json([
            'message' => "Imported {$importedCount} animes from page {$page}.",
        ], 200);
    }

    public function searchAnimeProvider(Request $request)
    {
        $query = $request->input('q');

        if (!$query) {
            return response()->json([
                'error' => 'Query parameter is required.',
            ], 400);
        }

        $animeData = $this->animeService->search($query);

        if ($animeData === null) {
            return response()->json([
                'error' => 'Anime not found.',
            ], 404);
        }

        return response()->json([
            'data' => $animeData->toArray(),
        ]);
    }
}
