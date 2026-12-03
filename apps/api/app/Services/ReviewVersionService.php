<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\CharacterList;
use App\Models\CharacterListReview;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\ReviewPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewVersionService
{
    public static function visibility(array $data, string $field = 'visibility', string $alias = 'is_public', ?string $default = null): ?string
    {
        return $data[$field] ?? (array_key_exists($alias, $data) ? ($data[$alias] ? 'public' : 'private') : $default);
    }

    public function apply(FranchiseList|AnimeList|CharacterList $target, array $data, bool $creating = false): void
    {
        $publication = $target->reviewPublication()->lockForUpdate()->firstOrFail();
        $franchise = $target instanceof FranchiseList;
        $class = $target instanceof CharacterList ? CharacterListReview::class : ($franchise ? FranchiseListReview::class : AnimeListReview::class);
        $current = $publication->currentId() ? $class::findOrFail($publication->currentId()) : null;
        if (! $creating && array_key_exists('review', $data)) {
            abort_unless(array_key_exists('expected_review_id', $data) && ($data['expected_review_id'] === null ? null : (int) $data['expected_review_id']) === $publication->currentId(), 409, 'Review changed. Reload the list before saving.');
        }
        $parent = ($franchise || $target instanceof CharacterList) ? $target : $target->franchiseList;
        $owner = $parent->user;
        ContentVisibility::validate($owner, $data['history_visibility'] ?? $publication->history_visibility, 'history_visibility');
        if (isset($data['history_visibility'])) {
            $publication->update(['history_visibility' => $data['history_visibility']]);
        }
        $visibility = self::visibility($data, 'review_visibility', 'review_is_public');
        if ($visibility !== null) {
            ContentVisibility::validate($owner, $visibility, 'review_visibility');
        }
        // O aviso de spoiler vale por versão: o texto novo herda o da versão atual se não vier outro.
        $spoilers = array_key_exists('review_contains_spoilers', $data) ? (bool) $data['review_contains_spoilers'] : null;
        $text = isset($data['review']) ? trim($data['review']) : '';
        if ($text !== '' && (! $current || $text !== $current->review)) {
            ContentVisibility::validate($owner, $visibility ?? $current?->visibility ?? $parent->visibility, 'review_visibility');
            $target->reviews()->create([
                'review' => $text,
                'visibility' => $visibility ?? $current?->visibility ?? $parent->visibility,
                'contains_spoilers' => $spoilers ?? $current?->contains_spoilers ?? false,
            ]);
        } elseif ($current && ($visibility !== null || $spoilers !== null)) {
            if ($visibility !== null) {
                ContentVisibility::validate($owner, $visibility, 'review_visibility');
            }
            $current->update(array_filter(['visibility' => $visibility, 'contains_spoilers' => $spoilers], fn ($value) => $value !== null));
        }
    }

    public function requireCompletedReview(FranchiseList $list): void
    {
        if ($list->isCompleted()) {
            $id = $list->reviewPublication()->firstOrFail()->currentId();
            if (! $id || trim((string) FranchiseListReview::find($id)?->review) === '') {
                throw ValidationException::withMessages(['review' => 'A completed franchise list requires a review.']);
            }
        }
    }

    public function setVisibility(FranchiseList|CharacterList $list, FranchiseListReview|AnimeListReview|CharacterListReview $review, array $data): FranchiseListReview|AnimeListReview|CharacterListReview
    {
        return DB::transaction(function () use ($list, $review, $data) {
            $owner = ContentVisibility::lockOwner($list->user_id);
            $list->newQuery()->whereKey($list->id)->lockForUpdate()->firstOrFail();
            ReviewPublication::whereKey($review->review_publication_id)->lockForUpdate()->firstOrFail();
            $review = $review->newQuery()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            $visibility = self::visibility($data);
            ContentVisibility::validate($owner, $visibility);
            $review->update(['visibility' => $visibility]);

            return $review->newQuery()->withVersionState()->findOrFail($review->id);
        });
    }

    public function delete(FranchiseList|CharacterList $list, FranchiseListReview|AnimeListReview|CharacterListReview $review): void
    {
        DB::transaction(function () use ($list, $review): void {
            ContentVisibility::lockOwner($list->user_id);
            $locked = $list->newQuery()->whereKey($list->id)->lockForUpdate()->firstOrFail();
            if ($locked instanceof FranchiseList) {
                $locked->load('status');
            }
            $publication = ReviewPublication::whereKey($review->review_publication_id)->lockForUpdate()->firstOrFail();
            if ($review instanceof FranchiseListReview && $publication->currentId() === $review->id && $locked->isCompleted()) {
                throw ValidationException::withMessages(['review' => 'The current review of a completed franchise list cannot be deleted.']);
            }
            $review->delete();
        });
    }
}
