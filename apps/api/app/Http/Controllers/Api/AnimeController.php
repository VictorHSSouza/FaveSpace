<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AnimeController extends Controller
{
    public function __construct(private \App\Services\AnimeService $animeService) {}

    public function search(Request $request)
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
