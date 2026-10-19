<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFranchiseListRequest;
use App\Http\Requests\UpdateFranchiseListRequest;
use App\Http\Requests\UpdateFranchiseListSeasonRequest;
use App\Http\Requests\UpdateAnimeListReviewVisibilityRequest;
use App\Http\Resources\AnimeListResource;
use App\Http\Resources\AnimeListReviewResource;
use App\Http\Resources\FranchiseListResource;
use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\User;
use App\Services\FranchiseListService;
use App\Services\FranchiseService;
use Illuminate\Http\Request;

class FranchiseListController extends Controller
{
    public function __construct(
        private FranchiseListService $franchiseListService,
        private FranchiseService $franchiseService,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', FranchiseList::class);

        $lists = FranchiseList::query()
            ->with([
                'franchise.representative.images',
                'status',
                'reviews',
                'scores',
                'seasons.anime',
                'seasons.status',
                'seasons.reviews',
                'seasons.scores',
            ])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return FranchiseListResource::collection($lists);
    }

    public function publicIndex(Request $request, User $user)
    {
        $this->authorize('viewAny', FranchiseList::class);

        $lists = FranchiseList::query()
            ->with([
                'franchise.representative.images',
                'status',
                'publicReviews',
                'scores',
                'seasons.anime',
                'seasons.status',
                'seasons.publicReviews',
                'seasons.scores',
            ])
            ->where('user_id', $user->id)
            ->where('is_public', true)
            ->latest()
            ->get();

        return FranchiseListResource::collection($lists);
    }

    public function store(StoreFranchiseListRequest $request)
    {
        $list = $this->franchiseListService->create($request->validated(), $request->user()->id);

        return (new FranchiseListResource($list))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, FranchiseList $franchiseList)
    {
        $this->authorize('view', $franchiseList);

        $this->franchiseService->syncSeasonStubsForFranchise($franchiseList->franchise_id);

        $franchiseList->load([
            'franchise.representative.images',
            'status',
            'reviews',
            'scores',
            'seasons.anime',
            'seasons.status',
            'seasons.reviews',
            'seasons.scores',
            'user',
        ]);

        return new FranchiseListResource($franchiseList);
    }

    public function update(UpdateFranchiseListRequest $request, FranchiseList $franchiseList)
    {
        $list = $this->franchiseListService->update($franchiseList, $request->validated());

        return new FranchiseListResource($list);
    }

    public function destroy(Request $request, FranchiseList $franchiseList)
    {
        $this->authorize('delete', $franchiseList);

        $franchiseList->delete();

        return response()->json([
            'message' => 'Franchise list entry deleted successfully.',
        ]);
    }

    public function updateSeason(
        UpdateFranchiseListSeasonRequest $request,
        FranchiseList $franchiseList,
        AnimeList $animeList,
    ) {
        $season = $this->franchiseListService->updateSeason(
            $franchiseList,
            $animeList,
            $request->validated()
        );

        return new AnimeListResource($season);
    }

    public function updateReviewVisibility(
        UpdateAnimeListReviewVisibilityRequest $request,
        FranchiseList $franchiseList,
        FranchiseListReview $review,
    ) {
        $this->authorize('update', $franchiseList);

        if ($review->franchise_list_id !== $franchiseList->id) {
            abort(404);
        }

        $review->update([
            'is_public' => $franchiseList->resolveReviewVisibility(
                $request->boolean('is_public'),
                isFirstReview: false,
            ),
        ]);

        return response()->json(['data' => [
            'id' => $review->id,
            'review' => $review->review,
            'is_public' => (bool) $review->fresh()->is_public,
        ]]);
    }

    public function destroyReview(Request $request, FranchiseList $franchiseList, FranchiseListReview $review)
    {
        $this->authorize('update', $franchiseList);

        if ($review->franchise_list_id !== $franchiseList->id) {
            abort(404);
        }

        $review->delete();

        return response()->json(['message' => 'Review deleted successfully.']);
    }

    public function updateSeasonReviewVisibility(
        UpdateAnimeListReviewVisibilityRequest $request,
        FranchiseList $franchiseList,
        AnimeList $animeList,
        AnimeListReview $review,
    ) {
        $this->authorize('update', $franchiseList);

        if ($animeList->franchise_list_id !== $franchiseList->id || $review->anime_list_id !== $animeList->id) {
            abort(404);
        }

        $review->update([
            'is_public' => $franchiseList->resolveReviewVisibility(
                $request->boolean('is_public'),
                isFirstReview: false,
            ),
        ]);

        return new AnimeListReviewResource($review->fresh());
    }

    public function destroySeasonReview(
        Request $request,
        FranchiseList $franchiseList,
        AnimeList $animeList,
        AnimeListReview $review,
    ) {
        $this->authorize('update', $franchiseList);

        if ($animeList->franchise_list_id !== $franchiseList->id || $review->anime_list_id !== $animeList->id) {
            abort(404);
        }

        $review->delete();

        return response()->json(['message' => 'Review deleted successfully.']);
    }
}
