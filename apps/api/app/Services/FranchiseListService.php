<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use Illuminate\Support\Carbon;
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
            $list = new FranchiseList([
                ...collect($data)->only(['franchise_id', 'status_id', 'progress', 'score', 'favorite'])->all(),
                'user_id' => $userId,
                'visibility' => $visibility,
            ]);
            $this->applyWatchDates($list, $data);
            $list->save();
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
            $this->applyWatchDates($list, $data);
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

    /**
     * Uma temporada que ainda não estreou não pode ser vista: só aceita "Plan to Watch" (ou nenhum
     * status). Nota, progresso, resenha, data de conclusão e tier manual ficam para depois da estreia.
     */
    private function rejectRatingBeforePremiere(AnimeList $season, array $data): void
    {
        if ($season->anime()->releasedBy(now())->exists()) {
            return;
        }
        $message = 'This season has not premiered yet.';
        $errors = [];
        foreach (['score', 'progress', 'completed_at', 'review', 'tier_id'] as $field) {
            if (($data[$field] ?? null) !== null && $data[$field] !== '') {
                $errors[$field] = $message;
            }
        }
        if (($data['tier_mode'] ?? null) === 'manual') {
            $errors['tier_mode'] = $message;
        }
        $statusId = $data['status_id'] ?? null;
        if ($statusId !== null && AnimeListStatus::query()->whereKey($statusId)->value('status') !== 'Plan to Watch') {
            $errors['status_id'] = 'A season that has not premiered can only be planned to watch.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Data de conclusão informada para a temporada: exige o status Completed no resultado. Sem
     * data, concluir grava o momento atual (TracksWatchDates).
     */
    private function applySeasonCompletion(AnimeList $season, array $data): void
    {
        if (! array_key_exists('completed_at', $data)) {
            return;
        }
        $season->completed_at = CompletionMoment::parse($data['completed_at']);
        $completedId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
        if ($season->completed_at !== null && (int) $season->status_id !== (int) $completedId) {
            throw ValidationException::withMessages(['completed_at' => 'A completion date requires the Completed status.']);
        }
    }

    /**
     * Datas de início e conclusão informadas pela pessoa (para corrigir o histórico). A conclusão
     * exige o status Completed no resultado e não pode vir antes do início.
     */
    private function applyWatchDates(FranchiseList $list, array $data): void
    {
        if (! array_key_exists('started_at', $data) && ! array_key_exists('completed_at', $data)) {
            return;
        }
        if (array_key_exists('started_at', $data)) {
            $list->started_at = $data['started_at'] !== null ? Carbon::parse($data['started_at'])->startOfDay() : null;
        }
        if (array_key_exists('completed_at', $data)) {
            $list->completed_at = CompletionMoment::parse($data['completed_at']);
        }
        $completedId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
        if (($data['completed_at'] ?? null) !== null && (int) $list->status_id !== (int) $completedId) {
            throw ValidationException::withMessages(['completed_at' => 'A completion date requires the Completed status.']);
        }
        // Compara os dias: o início automático tem hora, e a conclusão pode ter só o dia.
        if ($list->started_at !== null && $list->completed_at !== null
            && $list->completed_at->toDateString() < $list->started_at->toDateString()) {
            throw ValidationException::withMessages(['completed_at' => 'The completion date cannot be before the start date.']);
        }
    }

    public function updateSeason(FranchiseList $list, AnimeList $season, array $data): AnimeList
    {
        abort_unless($season->franchise_list_id === $list->id, 404);

        return DB::transaction(function () use ($list, $season, $data) {
            ContentVisibility::lockOwner($list->user_id);
            $list = FranchiseList::whereKey($list->id)->lockForUpdate()->firstOrFail()->load('status');
            $season = AnimeList::whereKey($season->id)->lockForUpdate()->firstOrFail();
            $this->rejectRatingBeforePremiere($season, $data);
            if ($list->isCompleted() && array_key_exists('status_id', $data)) {
                $completedId = AnimeListStatus::where('status', 'Completed')->value('id');
                // Uma temporada que estreou depois da conclusão da franquia tem status próprio.
                $releasedThen = $season->anime()->releasedBy(self::completionDate($list))->exists();
                if ($releasedThen && (int) $data['status_id'] !== (int) $completedId) {
                    throw ValidationException::withMessages(['status_id' => 'Cannot change season status while the franchise list is Completed.']);
                }
            }
            $previousScore = $season->score;
            $season->fill(collect($data)->only(['status_id', 'progress', 'score'])->all());
            $this->applySeasonCompletion($season, $data);
            $season->save();
            $previousReviewId = $season->reviewPublication()->value('current_anime_review_id');
            $this->versions->apply($season, $data);
            $reviewed = $season->reviewPublication()->value('current_anime_review_id') !== $previousReviewId;
            if (isset($data['score'])) {
                $season->recordScoreHistory((float) $data['score'], $previousScore !== null ? (float) $previousScore : null);
            }
            TierService::sync($season, $data);
            TierService::sync($list);
            // Uma resenha nova da temporada vira um item próprio no feed; subir a franquia junto
            // mostraria a mesma atividade duas vezes.
            if ($reviewed) {
                $season->forceFill(['review_updated_at' => now()])->saveQuietly();
            } else {
                $list->touch();
            }

            $season = $season->fresh()->load([
                'tier', 'anime.genres', 'anime.images', 'status', 'reviewPublication',
                'scores' => fn ($scores) => $scores->latest('id')->limit(10),
            ]);
            $season->setRelation('franchiseList', $list);
            CurrentReviews::load([$season], 'current_anime_review_id', fn ($reviews) => $reviews->current()
                ->visibleTo($list->user)->withInteractionCounts($list->user)->withSavedState($list->user));

            return $season;
        });
    }

    private function loadForOwner(FranchiseList $list): FranchiseList
    {
        $viewer = $list->user;

        $list = $list->fresh()->load([
            'tier', 'seasons.tier', 'franchise.representative.images', 'franchise.representative.genres', 'status', 'reviewPublication', 'seasons.reviewPublication',
            'scores' => fn ($scores) => $scores->latest('id')->limit(10),
            'seasons.anime.genres', 'seasons.anime.images', 'seasons.status',
            'seasons.scores' => fn ($scores) => $scores->latest('id')->limit(10),
        ]);
        CurrentReviews::loadWithSeasons([$list], fn ($reviews) => $reviews->current()->visibleTo($viewer)
            ->withInteractionCounts($viewer)->withSavedState($viewer));

        return $this->withSpinOffs($list);
    }

    /** Marca as temporadas fora da linha principal da franquia (ver FranchiseService::markSpinOffs). */
    public function withSpinOffs(FranchiseList $list): FranchiseList
    {
        $this->franchiseService->markSpinOffs(
            $list->seasons->pluck('anime'),
            $list->franchise?->representative_anime_id,
        );

        return $list;
    }

    public function createSeasonStubs(FranchiseList $list): void
    {
        $animeIds = Anime::query()
            ->where('franchise_id', $list->franchise_id)
            ->pluck('id');

        // Concluir a franquia conclui só o que já tinha estreado na conclusão (ver markSeasonsCompleted).
        $completedId = null;
        $releasedIds = [];
        if ($list->relationLoaded('status') ? $list->isCompleted() : $list->fresh()->load('status')->isCompleted()) {
            $completedId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
            $releasedIds = array_flip(Anime::query()->whereKey($animeIds)->releasedBy(self::completionDate($list))->pluck('id')->all());
        }

        foreach ($animeIds as $animeId) {
            AnimeList::query()->firstOrCreate(
                [
                    'franchise_list_id' => $list->id,
                    'anime_id' => $animeId,
                ],
                [
                    'status_id' => isset($releasedIds[$animeId]) ? $completedId : null,
                    'progress' => null,
                    'score' => null,
                ]
            );
        }
    }

    /**
     * Concluir a franquia conclui as temporadas que já tinham estreado na data da conclusão. As que
     * estrearam depois (uma temporada nova) ou ainda não estrearam ficam como estão: sem status até
     * a pessoa marcar, ou até concluir a franquia de novo depois da estreia.
     */
    public function markSeasonsCompleted(FranchiseList $list): void
    {
        $completedId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
        if (! $completedId) {
            return;
        }

        $list->seasons()
            ->whereHas('anime', fn ($anime) => $anime->releasedBy(self::completionDate($list)))
            ->where(fn ($seasons) => $seasons->whereNull('status_id')->orWhere('status_id', '!=', $completedId)->orWhereNull('completed_at'))
            ->update(['status_id' => $completedId, 'completed_at' => $list->completed_at ?? now()]);
    }

    /** Até quando uma temporada precisa ter estreado para contar como vista na conclusão da franquia. */
    public static function completionDate(FranchiseList $list): \DateTimeInterface
    {
        return $list->completed_at ?? now();
    }
}
