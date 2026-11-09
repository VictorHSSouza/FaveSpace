<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchAnimeRequest;
use App\Http\Resources\AnimeResource;
use App\Models\Anime;
use Illuminate\Http\Request;

class AnimeController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::forActiveProvider()
            ->withPublicFavoriteState($request->user())
            ->withoutHentai()
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25);

        return AnimeResource::collection($animes);
    }

    public function all(Request $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::forActiveProvider()
            ->withPublicFavoriteState($request->user())
            ->withoutHentai()
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25);

        return AnimeResource::collection($animes);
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

        $anime->loadPublicFavoriteState($request->user());
        $anime->load([
            'images',
            'genres',
            'studios',
            'tags',
            'staff',
            'relatedAnimes' => fn ($query) => $query->forActiveProvider()->withoutHentai()->with('images'),
        ]);
        $anime->loadCount('franchiseMembers as seasons_count');

        return new AnimeResource($anime);
    }

    public function search(SearchAnimeRequest $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = Anime::forActiveProvider()
            ->withPublicFavoriteState($request->user())
            ->withoutHentai()
            ->search($request->filters())
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25);

        return AnimeResource::collection($animes);
    }
}
