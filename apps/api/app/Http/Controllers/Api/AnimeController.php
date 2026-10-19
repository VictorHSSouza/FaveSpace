<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchAnimeRequest;
use App\Http\Requests\SearchFranchiseRequest;
use App\Http\Resources\AnimeResource;
use App\Http\Resources\FranchiseResource;
use App\Models\Anime;
use App\Models\Franchise;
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

        $franchises = Franchise::forActiveProvider()
            ->has('animes')
            ->whereDoesntHave('animes', function ($query) {
                $query->where(function ($builder) {
                    $builder->where('is_adult', true)
                        ->orWhereHas('genres', fn ($g) => $g->whereRaw('LOWER(name) = ?', ['hentai']));
                });
            })
            ->with('representative.images')
            ->orderBy('title')
            ->paginate(25);

        $franchises->setCollection(
            $franchises->getCollection()->map(
                fn (Franchise $franchise) => $this->franchiseService->details($franchise, withSeasons: false, withStaff: false)
            )
        );

        return FranchiseResource::collection($franchises);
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

        $model = $this->franchiseService->resolve($franchise);

        if (! $model) {
            abort(404);
        }

        return new FranchiseResource($this->franchiseService->details($model, withSeasons: true, withStaff: true));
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

        $filters = $request->filters();

        $query = Franchise::forActiveProvider()
            ->has('animes')
            ->whereDoesntHave('animes', function ($builder) {
                $builder->where(function ($inner) {
                    $inner->where('is_adult', true)
                        ->orWhereHas('genres', fn ($g) => $g->whereRaw('LOWER(name) = ?', ['hentai']));
                });
            })
            ->with('representative.images');

        if (! empty($filters['q']) || ! empty($filters['title'])) {
            $term = $filters['q'] ?? $filters['title'];
            $query->where(function ($builder) use ($term) {
                $builder->where('title', 'like', "%{$term}%")
                    ->orWhere('title_english', 'like', "%{$term}%")
                    ->orWhereHas('animes', function ($animes) use ($term) {
                        $animes->where('title', 'like', "%{$term}%")
                            ->orWhere('title_english', 'like', "%{$term}%")
                            ->orWhere('title_japanese', 'like', "%{$term}%");
                    });
            });
        }

        foreach (['type', 'status', 'season'] as $exact) {
            if (! empty($filters[$exact])) {
                $value = $filters[$exact];
                $query->whereHas('animes', fn ($a) => $a->where($exact, $value));
            }
        }

        if (! empty($filters['year'])) {
            $year = (int) $filters['year'];
            $query->whereHas('animes', function ($a) use ($year) {
                $a->where('season_year', $year)->orWhereYear('start_date', $year);
            });
        }

        if (isset($filters['score_min']) && $filters['score_min'] !== null && $filters['score_min'] !== '') {
            $query->whereHas('animes', fn ($a) => $a->where('score', '>=', (float) $filters['score_min']));
        }

        if (isset($filters['seasons_min']) && $filters['seasons_min'] !== null && $filters['seasons_min'] !== '') {
            $query->has('animes', '>=', (int) $filters['seasons_min']);
        }

        $genres = array_filter(array_map('trim', explode(',', (string) ($filters['genres'] ?? $filters['genre'] ?? ''))));
        foreach ($genres as $genre) {
            $query->whereHas('animes.genres', function ($builder) use ($genre) {
                $builder->where('name', 'like', "%{$genre}%")
                    ->orWhere('slug', 'like', "%{$genre}%");
            });
        }

        $sort = $filters['sort'] ?? 'title';
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($sort === 'seasons_count') {
            $query->withCount('animes as seasons_count')->orderBy('seasons_count', $order);
        } else {
            $query->orderBy('title', $order);
        }

        $franchises = $query->paginate(25);

        if ($franchises->isEmpty()) {
            return response()->json([
                'message' => 'No franchises found.',
            ], 404);
        }

        $franchises->setCollection(
            $franchises->getCollection()->map(
                fn (Franchise $franchise) => $this->franchiseService->details($franchise, withSeasons: false, withStaff: false)
            )
        );

        return FranchiseResource::collection($franchises);
    }
}
