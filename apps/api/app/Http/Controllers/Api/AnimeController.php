<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Anime;
use App\Services\AnimeService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AnimeController extends Controller
{
    public function __construct(private AnimeService $animeService) {}

    public function index(Request $request)
    {
        if (!$request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::all();
        return response()->json(['data' => $animes]);
    }

    public function show(Request $request, Anime $anime)
    {
        if (!$request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        return response()->json(['data' => $anime]);
    }

    public function import(Request $request)
    {
        if (!$request->user()->can('anime.import')) {
            return response()->json([
                'message' => 'You are not authorized to import animes.',
            ], 403);
        }
    
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 25);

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

    public function search(Request $request)
    {
        if (!$request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $query = $request->input('q');
        $animes = Anime::where('title', 'like', "%{$query}%")->paginate(25);

        if ($animes->isEmpty()) {
            return response()->json([
                'message' => 'No animes found.',
            ], 404);
        }

        return response()->json(['data' => $animes]);
    }
}
