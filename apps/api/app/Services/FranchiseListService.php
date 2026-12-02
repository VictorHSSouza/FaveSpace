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
    public function __construct(private FranchiseService $franchiseService, private ReviewVersionService $versions) {}

    public function create(array $data, int $userId): FranchiseList
    {
        return DB::transaction(function () use ($data, $userId) {
            $owner = ContentVisibility::lockOwner($userId);
            $visibility = ReviewVersionService::visibility($data, default: $owner->defaultContentVisibility());
            ContentVisibility::validate($owner, $visibility);
            $list = FranchiseList::create([
                ...collect($data)->only(['franchise_id', 'status_id', 'progress', 'score', 'favorite'])->all(),
                'user_id' => $userId,
                'visibility' => $visibility,
            ]);
            $list->load('status');
            $list->recordScoreHistory($data['score'] ?? null);
            $this->versions->apply($list, $data, creating: true);
            $this->versions->requireCompletedReview($list);
            $this->createSeasonStubs($list);
            if ($list->isCompleted()) {
                $this->markSeasonsCompleted($list);
            }

            TierService::sync($list, $data);

            return $this->loadForOwner($list);
        });
    }

    public function update(FranchiseList $list, array $data): FranchiseList
    {
        return DB::transaction(function () use ($list, $data) {
            $owner = ContentVisibility::lockOwner($list->user_id);
            $list = FranchiseList::whereKey($list->id)->lockForUpdate()->firstOrFail();
            $previousScore = $list->score;
            $list->fill(collect($data)->only(['status_id', 'progress', 'score', 'favorite'])->all());
            if (($visibility = ReviewVersionService::visibility($data)) !== null) {
                $list->visibility = $visibility;
            }
            ContentVisibility::validate($owner, $list->visibility);
            $list->save();
            $list->load('status');
            $this->versions->apply($list, $data);
            if (array_key_exists('status_id', $data)) {
                $this->versions->requireCompletedReview($list);
            }
            if (array_key_exists('score', $data)) {
                $list->recordScoreHistory($data['score'] !== null ? (float) $data['score'] : null, $previousScore !== null ? (float) $previousScore : null);
            }
            if ($list->isCompleted()) {
                $this->franchiseService->syncSeasonStubsForFranchise($list->franchise_id);
                $this->markSeasonsCompleted($list);
            }

            TierService::sync($list, $data);

            return $this->loadForOwner($list);
        });
    }

    public function updateSeason(FranchiseList $list, AnimeList $season, array $data): AnimeList
    {
        abort_unless($season->franchise_list_id === $list->id, 404);

        return DB::transaction(function () use ($list, $season, $data) {
            ContentVisibility::lockOwner($list->user_id);
            $list = FranchiseList::whereKey($list->id)->lockForUpdate()->firstOrFail()->load('status');
            $season = AnimeList::whereKey($season->id)->lockForUpdate()->firstOrFail();
            if ($list->isCompleted() && array_key_exists('status_id', $data)) {
                $completedId = AnimeListStatus::where('status', 'Completed')->value('id');
                if ((int) $data['status_id'] !== (int) $completedId) {
                    throw ValidationException::withMessages(['status_id' => 'Cannot change season status while the franchise list is Completed.']);
                }
            }
            $previousScore = $season->score;
            $season->fill(collect($data)->only(['status_id', 'progress', 'score'])->all())->save();
            $this->versions->apply($season, $data);
            if (isset($data['score'])) {
                $season->recordScoreHistory((float) $data['score'], $previousScore !== null ? (float) $previousScore : null);
            }
            TierService::sync($season, $data);
            TierService::sync($list);
            $list->touch();

            return $season->fresh()->load([
                'tier', 'anime.genres', 'status', 'reviewPublication',
                'reviews' => fn ($reviews) => $reviews->current()->visibleTo($list->user)->withInteractionCounts($list->user)->withSavedState($list->user),
                'scores' => fn ($scores) => $scores->latest('id')->limit(10),
            ]);
        });
    }

    private function loadForOwner(FranchiseList $list): FranchiseList
    {
        $viewer = $list->user;

        return $list->fresh()->load([
            'tier', 'seasons.tier', 'franchise.representative.images', 'franchise.representative.genres', 'status', 'reviewPublication', 'seasons.reviewPublication',
            'reviews' => fn ($reviews) => $reviews->current()->visibleTo($viewer)->withInteractionCounts($viewer)->withSavedState($viewer),
            'scores' => fn ($scores) => $scores->latest('id')->limit(10),
            'seasons.anime.genres', 'seasons.status',
            'seasons.reviews' => fn ($reviews) => $reviews->current()->visibleTo($viewer)->withInteractionCounts($viewer)->withSavedState($viewer),
            'seasons.scores' => fn ($scores) => $scores->latest('id')->limit(10),
        ]);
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

        $list->seasons()
            ->where(fn ($seasons) => $seasons->whereNull('status_id')->orWhere('status_id', '!=', $completedId)->orWhereNull('completed_at'))
            ->update(['status_id' => $completedId, 'completed_at' => now()]);
    }
}
