<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchLibraryRequest;
use App\Http\Requests\StoreFranchiseListRequest;
use App\Http\Requests\UpdateAnimeListReviewVisibilityRequest;
use App\Http\Requests\UpdateFranchiseListRequest;
use App\Http\Requests\UpdateFranchiseListSeasonRequest;
use App\Http\Resources\AnimeListResource;
use App\Http\Resources\AnimeListReviewResource;
use App\Http\Resources\FranchiseListResource;
use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\User;
use App\Services\ContentVisibility;
use App\Services\CurrentReviews;
use App\Services\FranchiseListService;
use App\Services\LibrarySearch;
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

    public function statuses(): JsonResponse
    {
        $this->authorize('viewAny', FranchiseList::class);

        return response()->json([
            'data' => AnimeListStatus::query()->orderBy('id')->get(['id', 'status']),
        ]);
    }

    public function index(SearchLibraryRequest $request)
    {
        $this->authorize('viewAny', FranchiseList::class);

        $lists = LibrarySearch::lists($request->user(), $request->user()->id, $request->filters())
            ->withPublicFavoriteState($request->user())
            ->available()
            ->with($this->listRelations($request))
            ->where('user_id', $request->user()->id)
            ->paginate($this->perPage($request))->withQueryString();
        $this->loadListReviews($request, $lists->getCollection());

        return FranchiseListResource::collection($lists);
    }

    public function publicIndex(SearchLibraryRequest $request, User $user)
    {
        $this->authorize('viewAny', FranchiseList::class);

        $lists = LibrarySearch::lists($request->user(), $user->id, $request->filters())
            ->withPublicFavoriteState($request->user())
            ->available()
            ->with($this->listRelations($request))
            ->where('user_id', $user->id)
            ->whereNotIn('user_id', $request->user()->blockedUserIds())
            ->visibleTo($request->user())
            ->paginate($this->perPage($request))->withQueryString();
        $this->loadListReviews($request, $lists->getCollection());

        return FranchiseListResource::collection($lists);
    }

    /** A tier list só desenha capa, título, nota e tier: o resto da entrada fica de fora. */
    private function isTierView(SearchLibraryRequest $request): bool
    {
        return ($request->filters()['view'] ?? null) === 'tier';
    }

    /** `card`: o que o card da entrada mostra (resenha atual sem contadores, temporadas sem detalhes). */
    private function isCardView(SearchLibraryRequest $request): bool
    {
        return ($request->filters()['view'] ?? null) === 'card';
    }

    private function perPage(SearchLibraryRequest $request): int
    {
        return $this->isTierView($request) ? 100 : 25;
    }

    private function listRelations(SearchLibraryRequest $request): array
    {
        if ($this->isTierView($request)) {
            return ['tier', 'franchise.representative.images'];
        }
        $viewer = $request->user();
        if ($this->isCardView($request)) {
            return [
                'tier', 'franchise.representative.images', 'status', 'seasons',
                'reviews' => fn ($query) => $query->current()->visibleTo($viewer)->latest('id')->limit(1),
            ];
        }

        return [
            'tier', 'seasons.tier', 'franchise.representative.images', 'franchise.representative.genres',
            'status', 'reviewPublication', 'seasons.reviewPublication',
            'scores' => fn ($query) => $query->latest('id')->limit(10),
            'seasons.anime.genres',
            'seasons.status',
            'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
        ];
    }

    /** Formato completo: resenhas atuais das entradas e temporadas da página (CurrentReviews). */
    private function loadListReviews(SearchLibraryRequest $request, iterable $lists): void
    {
        if ($this->isTierView($request) || $this->isCardView($request)) {
            return;
        }
        $viewer = $request->user();
        CurrentReviews::loadWithSeasons($lists, fn ($query) => $query->current()->visibleTo($viewer)
            ->withInteractionCounts($viewer)->withSavedState($viewer)->latest('id')->limit(10));
    }

    public function seasons(SearchLibraryRequest $request)
    {
        return $this->seasonCollection($request, $request->user()->id);
    }

    public function publicSeasons(SearchLibraryRequest $request, User $user)
    {
        return $this->seasonCollection($request, $user->id);
    }

    private function seasonCollection(SearchLibraryRequest $request, int $ownerId)
    {
        $viewer = $request->user();
        $seasons = LibrarySearch::seasons($viewer, $ownerId, $request->filters())->with($this->isTierView($request) ? ['tier', 'anime.images'] : [
            'tier', 'anime.images', 'anime.genres', 'anime.studios', 'anime.tags', 'anime.staff',
            'status', 'reviewPublication',
            'scores' => fn ($query) => $query->latest('id')->limit(10),
        ])->paginate($this->perPage($request))->withQueryString();
        if (! $this->isTierView($request)) {
            CurrentReviews::load($seasons->getCollection(), 'current_anime_review_id', fn ($query) => $query->current()
                ->visibleTo($viewer)->withInteractionCounts($viewer)->withSavedState($viewer));
        }

        $seasons->getCollection()->loadMissing('franchiseList:id,user_id');

        return AnimeListResource::collection($seasons);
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

        $viewer = $request->user();
        $franchiseList->loadPublicFavoriteState($viewer);

        $franchiseList->load([
            'tier', 'seasons.tier', 'franchise.representative.images', 'franchise.representative.genres',
            'status', 'reviewPublication', 'seasons.reviewPublication',
            'scores' => fn ($query) => $query->latest('id')->limit(10),
            'seasons.anime.genres', 'seasons.anime.images',
            'seasons.status',
            'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
            'user',
        ]);
        CurrentReviews::loadWithSeasons([$franchiseList], fn ($query) => $query->current()->visibleTo($viewer)
            ->withInteractionCounts($viewer)->withSavedState($viewer)->latest('id')->limit(10));

        return new FranchiseListResource($this->franchiseListService->withSpinOffs($franchiseList));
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
