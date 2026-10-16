<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAnimeListRequest;
use App\Http\Requests\UpdateAnimeListRequest;
use App\Http\Resources\AnimeListResource;
use App\Models\AnimeList;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnimeListController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', AnimeList::class);

        $animeLists = AnimeList::with('anime', 'status', 'reviews')
            ->where('user_id', $request->user()->id)
            ->get();

        return AnimeListResource::collection($animeLists);
    }

    public function publicIndex(Request $request, User $user)
    {
        $this->authorize('viewAny', AnimeList::class);

        $animeLists = AnimeList::with('anime', 'status', 'reviews')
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

            if ($request->filled('review')) {
                $animeList->reviews()->create([
                    'review' => $request->review,
                ]);
            }

            return $animeList->load('anime', 'status', 'reviews');
        });

        return (new AnimeListResource($animeList))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAnimeListRequest $request, AnimeList $animeList)
    {
        $animeList = DB::transaction(function () use ($request, $animeList) {
            $animeList->update($request->only([
                'status_id',
                'progress',
                'score',
                'favorite',
                'is_public',
            ]));

            if ($request->exists('review')) {
                if ($request->filled('review')) {
                    $latest = $animeList->reviews()->latest()->first();
                    // cria se não existe review ainda, OU se o texto mudou
                    if (! $latest || $latest->review !== $request->review) {
                        $animeList->reviews()->create(['review' => $request->review]);
                    }
                }
            }

            return $animeList->fresh()->load('anime', 'status', 'reviews');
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
}
