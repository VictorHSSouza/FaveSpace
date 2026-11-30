<?php

namespace App\Services;

use App\Models\AnimeListReview;
use App\Models\CharacterList;
use App\Models\CharacterListReview;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ReviewAccessService
{
    public function resolve(User $viewer, string $kind, int $id): FranchiseListReview|AnimeListReview|CharacterListReview
    {
        $class = match ($kind) {
            'franchise' => FranchiseListReview::class,
            'anime' => AnimeListReview::class,
            'character' => CharacterListReview::class,
            default => abort(404),
        };
        $review = $class::findOrFail($id);
        $this->authorize($viewer, $review);

        return $review;
    }

    public function ownerList(FranchiseListReview|AnimeListReview|CharacterListReview $review): FranchiseList|CharacterList|null
    {
        return $review instanceof CharacterListReview ? $review->characterList : ($review instanceof FranchiseListReview ? $review->franchiseList : $review->animeList?->franchiseList);
    }

    public function authorize(User $viewer, Model $review): void
    {
        abort_unless($viewer->can($review instanceof CharacterListReview ? 'character.view' : 'anime.view') && ($review instanceof FranchiseListReview || $review instanceof AnimeListReview || $review instanceof CharacterListReview), 404);
        abort_unless($review->newQuery()->visibleTo($viewer)->whereKey($review->id)->exists(), 404);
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
