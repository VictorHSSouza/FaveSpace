<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchFranchiseRequest;
use App\Http\Resources\CommunityReviewResource;
use App\Http\Resources\FranchiseResource;
use App\Models\Franchise;
use App\Models\FranchiseListReview;
use App\Services\FranchiseService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FranchiseController extends Controller
{
    private function summaryRelations(): array
    {
        return [
            'representative.images',
            'animes' => fn ($query) => $query->select(['id', 'franchise_id', 'source', 'score', 'episodes', 'popularity', 'start_date', 'end_date', 'season_year', 'is_adult'])
                ->with(['genres', 'tags', 'studios']),
        ];
    }

    public function __construct(private FranchiseService $franchiseService) {}

    public function index(Request $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $franchises = Franchise::forActiveProvider()
            ->withPublicFavoriteState($request->user())
            ->has('animes')
            ->withoutHentai()
            ->with($this->summaryRelations())
            ->orderBy('title')
            ->paginate(25);

        $franchises->setCollection(
            $franchises->getCollection()->map(
                fn (Franchise $franchise) => $this->franchiseService->details($franchise, withSeasons: false, withStaff: false)
            )
        );

        return FranchiseResource::collection($franchises);
    }

    public function show(Request $request, int $franchise)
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

        $model->loadPublicFavoriteState($request->user());

        return new FranchiseResource($this->franchiseService->details($model, withSeasons: true, withStaff: true));
    }

    public function search(SearchFranchiseRequest $request)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $filters = $request->filters();

        $query = Franchise::forActiveProvider()
            ->withPublicFavoriteState($request->user())
            ->has('animes')
            ->withoutHentai()
            ->with($this->summaryRelations());

        if (! empty($filters['q']) || ! empty($filters['title'])) {
            $term = $filters['q'] ?? $filters['title'];
            $query->where(function ($builder) use ($term) {
                $builder->whereLike('title', "%{$term}%")
                    ->orWhereLike('title_english', "%{$term}%")
                    ->orWhereHas('animes', function ($animes) use ($term) {
                        $animes->whereLike('title', "%{$term}%")
                            ->orWhereLike('title_english', "%{$term}%")
                            ->orWhereLike('title_japanese', "%{$term}%");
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
                $builder->whereLike('name', "%{$genre}%")
                    ->orWhereLike('slug', "%{$genre}%");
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

        $franchises->setCollection(
            $franchises->getCollection()->map(
                fn (Franchise $franchise) => $this->franchiseService->details($franchise, withSeasons: false, withStaff: false)
            )
        );

        return FranchiseResource::collection($franchises);
    }

    public function reviews(Request $request, int $franchise): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('anime.view'), 403);
        $model = $this->franchiseService->resolve($franchise);
        abort_unless($model, 404);

        $reviews = FranchiseListReview::query()
            ->visibleTo($request->user())
            ->where('is_public', true)
            ->whereHas('franchiseList', fn ($lists) => $lists->where('franchise_id', $model->id)->where('is_public', true))
            ->with('franchiseList.user:id,name,username,avatar')
            ->withInteractionCounts($request->user())
            ->withSavedState($request->user())
            ->latest('id')
            ->paginate(25);

        return CommunityReviewResource::collection($reviews);
    }
}
