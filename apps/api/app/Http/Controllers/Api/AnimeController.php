<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchAnimeRequest;
use App\Http\Resources\AnimeResource;
use App\Models\Anime;
use App\Services\CatalogSearch;
use Illuminate\Http\Request;

class AnimeController extends Controller
{
    public function index(SearchAnimeRequest $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $animes = CatalogSearch::anime($request->filters())
            ->withPublicFavoriteState($request->user())
            ->withoutHentai()
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->paginate(25)->withQueryString();

        return AnimeResource::collection($animes);
    }

    public function all(SearchAnimeRequest $request)
    {
        return $this->index($request);
    }

    public function random(Request $request): AnimeResource
    {
        abort_unless($request->user()->can('anime.view'), 403);

        $anime = Anime::forActiveProvider()
            ->withoutHentai()
            ->withWhereHas('images', fn ($images) => $images->whereRaw("TRIM(image_url) <> ''"))
            ->withPublicFavoriteState($request->user())
            ->inRandomOrder()
            ->firstOrFail();

        return new AnimeResource($anime);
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
        return $this->index($request);
    }
}
