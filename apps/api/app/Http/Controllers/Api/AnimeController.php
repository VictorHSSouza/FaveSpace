<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchAnimeRequest;
use App\Http\Requests\SearchFranchiseRequest;
use App\Http\Resources\AnimeResource;
use App\Http\Resources\FranchiseResource;
use App\Models\Anime;
use App\Services\AnimeService;
use App\Services\FranchiseService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;

class AnimeController extends Controller
{
    public function __construct(
        private AnimeService $animeService,
        private FranchiseService $franchiseService,
    ) {}

    public function index(Request $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::forActiveProvider()
            ->withoutHentai()
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25);

        return AnimeResource::collection($animes);
    }

    public function franchises(Request $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $roots = Anime::forActiveProvider()
            ->withoutHentai()
            ->franchiseRoots()
            ->with('images')
            ->orderByRaw('start_date is null')
            ->orderBy('start_date')
            ->orderBy('title')
            ->paginate(25);

        $roots->setCollection(
            $roots->getCollection()->map(
                fn (Anime $root) => $this->franchiseService->details($root, withSeasons: false)
            )
        );

        return FranchiseResource::collection($roots);
    }

    public function all(Request $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::forActiveProvider()
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25);

        return AnimeResource::collection($animes);
    }

    public function franchise(Request $request, int $franchise)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $root = $this->franchiseService->resolveRoot($franchise);

        if (! $root) {
            abort(404);
        }

        return new FranchiseResource($this->franchiseService->details($root));
    }

    public function show(Request $request, Anime $anime)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        if ($anime->source !== config('services.anime.provider')) {
            abort(404);
        }

        $anime->load([
            'images',
            'genres',
            'studios',
            'tags',
            'staff',
            'relatedAnimes.images',
        ]);
        $anime->loadCount('franchiseMembers as seasons_count');

        return new AnimeResource($anime);
    }

    public function import(Request $request)
    {
        if (! $request->user()->can('anime.import')) {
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

    public function search(SearchAnimeRequest $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::forActiveProvider()
            ->withoutHentai()
            ->search($request->filters())
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25);

        if ($animes->isEmpty()) {
            return response()->json([
                'message' => 'No animes found.',
            ], 404);
        }

        return AnimeResource::collection($animes);
    }

    public function searchFranchises(SearchFranchiseRequest $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $roots = Anime::forActiveProvider()
            ->withoutHentai()
            ->franchiseRoots()
            ->franchiseSearch($request->filters())
            ->with('images')
            ->paginate(25);

        if ($roots->isEmpty()) {
            return response()->json([
                'message' => 'No franchises found.',
            ], 404);
        }

        $roots->setCollection(
            $roots->getCollection()->map(
                fn (Anime $root) => $this->franchiseService->details($root, withSeasons: false)
            )
        );

        return FranchiseResource::collection($roots);
    }
}
