<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FranchiseListService
{
    public function __construct(private FranchiseService $franchiseService) {}

    public function create(array $data, int $userId): FranchiseList
    {
        return DB::transaction(function () use ($data, $userId) {
            $list = FranchiseList::query()->create([
                'user_id' => $userId,
                'franchise_id' => $data['franchise_id'],
                'status_id' => $data['status_id'] ?? null,
                'progress' => $data['progress'] ?? null,
                'score' => $data['score'] ?? null,
                'favorite' => (bool) ($data['favorite'] ?? false),
                'is_public' => (bool) ($data['is_public'] ?? false),
            ]);

            $list->recordScoreHistory($data['score'] ?? null);

            $this->createSeasonStubs($list);

            if (($data['status_id'] ?? null) && $list->fresh()->isCompleted()) {
                $this->markSeasonsCompleted($list);
            }

            if (! empty($data['review'])) {
                $list->reviews()->create([
                    'review' => $data['review'],
                    'is_public' => $list->resolveReviewVisibility(isFirstReview: true),
                ]);
            }

            return $list->fresh()->load([
                'franchise.representative.images',
                'status',
                'reviews' => fn ($query) => $query->withInteractionCounts($list->user)->latest('id')->limit(10),
                'scores' => fn ($query) => $query->latest('id')->limit(10),
                'seasons.anime',
                'seasons.status',
                'seasons.reviews' => fn ($query) => $query->withInteractionCounts($list->user)->latest('id')->limit(10),
                'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
            ]);
        });
    }

    public function update(FranchiseList $list, array $data): FranchiseList
    {
        return DB::transaction(function () use ($list, $data) {
            $previousScore = $list->score;
            $wasCompleted = $list->isCompleted();

            $list->fill(collect($data)->only([
                'status_id',
                'progress',
                'score',
                'favorite',
                'is_public',
            ])->all());

            if (array_key_exists('score', $data) && $data['score'] === null) {
                $list->score = null;
            }

            $list->save();

            if (array_key_exists('score', $data)) {
                $list->recordScoreHistory(
                    $data['score'] !== null ? (float) $data['score'] : null,
                    $previousScore !== null ? (float) $previousScore : null
                );
            }

            $list->load('status');
            $isCompleted = $list->isCompleted();

            if ($isCompleted) {
                $this->franchiseService->syncSeasonStubsForFranchise($list->franchise_id);
                $this->markSeasonsCompleted($list->fresh());
            }

            $list->syncReviewsVisibilityFromList();

            if (! empty($data['review'])) {
                $latest = $list->reviews()->latest()->first();
                $isFirstReview = $latest === null;
                $textChanged = $latest && $latest->review !== $data['review'];
                $visibilityChanged = $latest
                    && array_key_exists('review_is_public', $data)
                    && (bool) $latest->is_public !== (bool) $data['review_is_public'];

                if ($isFirstReview || $textChanged || $visibilityChanged) {
                    $list->reviews()->create([
                        'review' => $data['review'],
                        'is_public' => $list->resolveReviewVisibility(
                            array_key_exists('review_is_public', $data)
                                ? (bool) $data['review_is_public']
                                : null,
                            $isFirstReview,
                        ),
                    ]);
                }
            }

            return $list->fresh()->load([
                'franchise.representative.images',
                'status',
                'reviews' => fn ($query) => $query->withInteractionCounts($list->user)->latest('id')->limit(10),
                'scores' => fn ($query) => $query->latest('id')->limit(10),
                'seasons.anime',
                'seasons.status',
                'seasons.reviews' => fn ($query) => $query->withInteractionCounts($list->user)->latest('id')->limit(10),
                'seasons.scores' => fn ($query) => $query->latest('id')->limit(10),
            ]);
        });
    }

    public function updateSeason(FranchiseList $list, AnimeList $season, array $data): AnimeList
    {
        if ($season->franchise_list_id !== $list->id) {
            abort(404);
        }

        $list->load('status');

        if ($list->isCompleted() && array_key_exists('status_id', $data)) {
            $completedId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
            if ((int) $data['status_id'] !== (int) $completedId) {
                throw ValidationException::withMessages([
                    'status_id' => 'Cannot change season status while the franchise list is Completed.',
                ]);
            }
        }

        return DB::transaction(function () use ($season, $data, $list) {
            $previousScore = $season->score;

            $season->fill(collect($data)->only([
                'status_id',
                'progress',
                'score',
            ])->all());

            if (array_key_exists('score', $data) && $data['score'] === null) {
                $season->score = null;
            }
            if (array_key_exists('status_id', $data) && $data['status_id'] === null) {
                $season->status_id = null;
            }
            if (array_key_exists('progress', $data) && $data['progress'] === null) {
                $season->progress = null;
            }

            $season->save();
            $list->touch();

            if (array_key_exists('score', $data) && $data['score'] !== null) {
                $season->recordScoreHistory(
                    (float) $data['score'],
                    $previousScore !== null ? (float) $previousScore : null
                );
            }

            if (! empty($data['review'])) {
                $latest = $season->reviews()->latest()->first();
                $isFirstReview = $latest === null;
                $textChanged = $latest && $latest->review !== $data['review'];

                if ($isFirstReview || $textChanged) {
                    $season->reviews()->create([
                        'review' => $data['review'],
                        'is_public' => $list->resolveReviewVisibility(
                            array_key_exists('review_is_public', $data)
                                ? (bool) $data['review_is_public']
                                : null,
                            $isFirstReview,
                        ),
                    ]);
                }
            }

            return $season->fresh()->load([
                'anime', 'status',
                'reviews' => fn ($query) => $query->withInteractionCounts($list->user)->latest('id')->limit(10),
                'scores' => fn ($query) => $query->latest('id')->limit(10),
            ]);
        });
    }

    public function createSeasonStubs(FranchiseList $list): void
    {
        $animeIds = Anime::query()
            ->where('franchise_id', $list->franchise_id)
            ->pluck('id');

        $statusId = null;
        if ($list->relationLoaded('status') ? $list->isCompleted() : $list->fresh()->load('status')->isCompleted()) {
            $statusId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
        }

        foreach ($animeIds as $animeId) {
            AnimeList::query()->firstOrCreate(
                [
                    'franchise_list_id' => $list->id,
                    'anime_id' => $animeId,
                ],
                [
                    'status_id' => $statusId,
                    'progress' => null,
                    'score' => null,
                ]
            );
        }
    }

    public function markSeasonsCompleted(FranchiseList $list): void
    {
        $completedId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
        if (! $completedId) {
            return;
        }

        $list->seasons()->update(['status_id' => $completedId]);
    }
}
