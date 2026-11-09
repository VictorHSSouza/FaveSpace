<?php

namespace App\Services;

use App\Models\AnimeListReview;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ReviewAccessService
{
    public function resolve(User $viewer, string $kind, int $id): FranchiseListReview|AnimeListReview
    {
        $class = match ($kind) {
            'franchise' => FranchiseListReview::class,
            'anime' => AnimeListReview::class,
            default => abort(404),
        };
        $review = $class::findOrFail($id);
        $this->authorize($viewer, $review);

        return $review;
    }

    public function ownerList(FranchiseListReview|AnimeListReview $review): ?FranchiseList
    {
        return $review instanceof FranchiseListReview ? $review->franchiseList : $review->animeList?->franchiseList;
    }

    public function authorize(User $viewer, Model $review): void
    {
        abort_unless($viewer->can('anime.view') && ($review instanceof FranchiseListReview || $review instanceof AnimeListReview), 404);
        $list = $this->ownerList($review);
        abort_unless($list && $list->available()->whereKey($list->id)->exists(), 404);
        abort_if($review->hidden_at !== null || $viewer->hasBlockedInteractionWith($list->user_id), 404);
        abort_unless($viewer->id === $list->user_id || ($list->is_public && $review->is_public), 404);
    }

    public function canRead(User $viewer, string $kind, int $id): bool
    {
        try {
            $this->resolve($viewer, $kind, $id);

            return true;
        } catch (HttpExceptionInterface|ModelNotFoundException) {
            return false;
        }
    }
}
