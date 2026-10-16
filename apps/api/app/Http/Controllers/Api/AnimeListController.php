<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAnimeListRequest;
use App\Http\Requests\UpdateAnimeListRequest;
use App\Http\Requests\UpdateAnimeListReviewVisibilityRequest;
use App\Http\Resources\AnimeListResource;
use App\Http\Resources\AnimeListReviewResource;
use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnimeListController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', AnimeList::class);

        $animeLists = AnimeList::with('anime', 'status', 'reviews', 'scores')
            ->where('user_id', $request->user()->id)
            ->get();

        return AnimeListResource::collection($animeLists);
    }

    public function publicIndex(Request $request, User $user)
    {
        $this->authorize('viewAny', AnimeList::class);

        $animeLists = AnimeList::with(['anime', 'status', 'publicReviews', 'scores'])
            ->where('user_id', $user->id)
            ->where('is_public', true)
            ->get();

        return AnimeListResource::collection($animeLists);
    }

    public function store(StoreAnimeListRequest $request)
    {
        $animeList = DB::transaction(function () use ($request) {
            $animeList = AnimeList::create([
                'user_id' => $request->user()->id,
                'anime_id' => $request->anime_id,
                'status_id' => $request->status_id,
                'progress' => $request->progress,
                'score' => $request->score,
                'favorite' => $request->favorite,
                'is_public' => $request->boolean('is_public', false),
            ]);

            $animeList->recordScoreHistory((int) $request->score);

            if ($request->filled('review')) {
                $animeList->reviews()->create([
                    'review' => $request->review,
                    'is_public' => $animeList->resolveReviewVisibility(isFirstReview: true),
                ]);
            }

            return $animeList->load('anime', 'status', 'reviews', 'scores');
        });

        return (new AnimeListResource($animeList))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAnimeListRequest $request, AnimeList $animeList)
    {
        $animeList = DB::transaction(function () use ($request, $animeList) {
            $previousScore = $animeList->score !== null ? (int) $animeList->score : null;

            $animeList->update($request->only([
                'status_id',
                'progress',
                'score',
                'favorite',
                'is_public',
            ]));

            if ($request->has('score')) {
                $animeList->recordScoreHistory((int) $request->score, $previousScore);
            }

            $animeList->syncReviewsVisibilityFromList();

            if ($request->has('reviews')) {
                $animeList->syncExistingReviewsVisibility($request->input('reviews', []));
            }

            if ($request->filled('review')) {
                $latest = $animeList->reviews()->latest()->first();
                $isFirstReview = $latest === null;
                $textChanged = $latest && $latest->review !== $request->review;
                $visibilityChanged = $latest
                    && $request->has('review_is_public')
                    && (bool) $latest->is_public !== $request->boolean('review_is_public');

                if ($isFirstReview || $textChanged || $visibilityChanged) {
                    $animeList->reviews()->create([
                        'review' => $request->review,
                        'is_public' => $animeList->resolveReviewVisibility(
                            $request->has('review_is_public')
                                ? $request->boolean('review_is_public')
                                : null,
                            $isFirstReview,
                        ),
                    ]);
                }
            }

            return $animeList->fresh()->load('anime', 'status', 'reviews', 'scores');
        });

        return new AnimeListResource($animeList);
    }

    public function destroy(Request $request, AnimeList $animeList)
    {
        $this->authorize('delete', $animeList);

        $animeList->delete();

        return response()->json([
            'message' => 'Anime list entry deleted successfully.',
        ], 200);
    }

    public function updateReviewVisibility(
        UpdateAnimeListReviewVisibilityRequest $request,
        AnimeList $animeList,
        AnimeListReview $review,
    ) {
        if ($review->anime_list_id !== $animeList->id) {
            abort(404);
        }

        $review->update([
            'is_public' => $animeList->resolveReviewVisibility(
                $request->boolean('is_public'),
                isFirstReview: false,
            ),
        ]);

        return new AnimeListReviewResource($review->fresh());
    }

    public function destroyReview(Request $request, AnimeList $animeList, AnimeListReview $review)
    {
        $this->authorize('update', $animeList);

        if ($review->anime_list_id !== $animeList->id) {
            abort(404);
        }

        $review->delete();

        return response()->json([
            'message' => 'Review deleted successfully.',
        ], 200);
    }
}
