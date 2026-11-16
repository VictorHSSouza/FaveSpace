<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFranchiseListRequest;
use App\Http\Requests\UpdateAnimeListReviewVisibilityRequest;
use App\Http\Requests\UpdateFranchiseListRequest;
use App\Http\Requests\UpdateFranchiseListSeasonRequest;
use App\Http\Resources\AnimeListResource;
use App\Http\Resources\AnimeListReviewResource;
use App\Http\Resources\FranchiseListResource;
use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\User;
use App\Services\ContentVisibility;
use App\Services\FranchiseListService;
use App\Services\ReviewVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FranchiseListController extends Controller
{
    public function __construct(
        private FranchiseListService $franchiseListService,
        private ReviewVersionService $versions,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', FranchiseList::class);

        $lists = FranchiseList::query()
            ->withPublicFavoriteState($request->user())
            ->available()
            ->with([
                'franchise.representative.images',
                'status', 'reviewPublication', 'seasons.reviewPublication',
                'reviews' => fn ($query) => $query->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->latest('id')->limit(10),
                'scores' => fn ($query) => $query->latest('id')->limit(10),
                'seasons.anime',
                'seasons.status',
                'seasons.reviews' => fn ($query) => $query->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->latest('id')->limit(10),
                'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
            ])
            ->where('user_id', $request->user()->id)
            ->latest()->orderByDesc('id')
            ->paginate(25);

        return FranchiseListResource::collection($lists);
    }

    public function publicIndex(Request $request, User $user)
    {
        $this->authorize('viewAny', FranchiseList::class);

        $lists = FranchiseList::query()
            ->withPublicFavoriteState($request->user())
            ->available()
            ->with([
                'franchise.representative.images',
                'status', 'reviewPublication', 'seasons.reviewPublication',
                'reviews' => fn ($query) => $query->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->latest('id')->limit(10),
                'scores' => fn ($query) => $query->latest('id')->limit(10),
                'seasons.anime',
                'seasons.status',
                'seasons.reviews' => fn ($query) => $query->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->latest('id')->limit(10),
                'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
            ])
            ->where('user_id', $user->id)
            ->whereNotIn('user_id', $request->user()->blockedUserIds())
            ->visibleTo($request->user())
            ->latest()->orderByDesc('id')
            ->paginate(25);

        return FranchiseListResource::collection($lists);
    }

    public function store(StoreFranchiseListRequest $request)
    {
        $list = $this->franchiseListService->create($request->validated(), $request->user()->id);
        $list->loadPublicFavoriteState($request->user());

        return (new FranchiseListResource($list))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, FranchiseList $franchiseList)
    {
        $this->authorize('view', $franchiseList);

        $reviews = 'reviews';
        $franchiseList->loadPublicFavoriteState($request->user());

        $franchiseList->load([
            'franchise.representative.images',
            'status', 'reviewPublication', 'seasons.reviewPublication',
            $reviews => fn ($query) => $query->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->latest('id')->limit(10),
            'scores' => fn ($query) => $query->latest('id')->limit(10),
            'seasons.anime',
            'seasons.status',
            'seasons.'.$reviews => fn ($query) => $query->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->latest('id')->limit(10),
            'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
            'user',
        ]);

        return new FranchiseListResource($franchiseList);
    }

    public function update(UpdateFranchiseListRequest $request, FranchiseList $franchiseList)
    {
        $list = $this->franchiseListService->update($franchiseList, $request->validated());
        $list->loadPublicFavoriteState($request->user());

        return new FranchiseListResource($list);
    }

    public function history(Request $request, FranchiseList $franchiseList, string $history): JsonResponse
    {
        return $this->historyResponse($request, $franchiseList, $history);
    }

    public function seasonHistory(Request $request, FranchiseList $franchiseList, AnimeList $animeList, string $history): JsonResponse
    {
        abort_unless($animeList->franchise_list_id === $franchiseList->id, 404);

        return $this->historyResponse($request, $franchiseList, $history, $animeList);
    }

    private function historyResponse(Request $request, FranchiseList $list, string $history, ?AnimeList $season = null): JsonResponse
    {
        $this->authorize('view', $list);
        abort_unless(in_array($history, ['reviews', 'scores'], true), 404);
        $target = $season ?? $list;
        $query = $target->{$history}();
        if ($history === 'reviews') {
            $query->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user());
        }

        return response()->json($query->latest('id')->orderByDesc('id')->paginate(25));
    }

    public function destroy(Request $request, FranchiseList $franchiseList)
    {
        $this->authorize('delete', $franchiseList);

        DB::transaction(function () use ($franchiseList): void {
            ContentVisibility::lockOwner($franchiseList->user_id);
            $franchiseList->delete();
        });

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

        $review = $this->versions->setVisibility($franchiseList, $review, $request->validated());

        return response()->json(['data' => [
            'id' => $review->id,
            'review' => $review->review,
            'is_public' => (bool) $review->fresh()->is_public, 'visibility' => $review->visibility,
        ]]);
    }

    public function destroyReview(Request $request, FranchiseList $franchiseList, FranchiseListReview $review)
    {
        $this->authorize('update', $franchiseList);

        if ($review->franchise_list_id !== $franchiseList->id) {
            abort(404);
        }

        $this->versions->delete($franchiseList, $review);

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

        $review = $this->versions->setVisibility($franchiseList, $review, $request->validated());

        return new AnimeListReviewResource($review->newQuery()->withVersionState()->findOrFail($review->id));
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

        $this->versions->delete($franchiseList, $review);

        return response()->json(['message' => 'Review deleted successfully.']);
    }
}
