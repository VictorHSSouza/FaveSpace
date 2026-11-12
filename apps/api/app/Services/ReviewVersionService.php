<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\AnimeListReview;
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

    public function apply(FranchiseList|AnimeList $target, array $data, bool $creating = false): void
    {
        $publication = $target->reviewPublication()->lockForUpdate()->firstOrFail();
        $franchise = $target instanceof FranchiseList;
        $class = $franchise ? FranchiseListReview::class : AnimeListReview::class;
        $current = $publication->currentId() ? $class::findOrFail($publication->currentId()) : null;
        if (! $creating && array_key_exists('review', $data)) {
            abort_unless(array_key_exists('expected_review_id', $data) && ($data['expected_review_id'] === null ? null : (int) $data['expected_review_id']) === $publication->currentId(), 409, 'Review changed. Reload the list before saving.');
        }
        if (isset($data['history_visibility'])) {
            $publication->update(['history_visibility' => $data['history_visibility']]);
        }
        $visibility = self::visibility($data, 'review_visibility', 'review_is_public');
        $text = isset($data['review']) ? trim($data['review']) : '';
        if ($text !== '' && (! $current || $text !== $current->review)) {
            $parent = $franchise ? $target : $target->franchiseList;
            $target->reviews()->create(['review' => $text, 'visibility' => $visibility ?? $current?->visibility ?? $parent->visibility]);
        } elseif ($current && $visibility !== null) {
            $current->update(['visibility' => $visibility]);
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

    public function delete(FranchiseList $list, FranchiseListReview|AnimeListReview $review): void
    {
        DB::transaction(function () use ($list, $review): void {
            $locked = FranchiseList::whereKey($list->id)->lockForUpdate()->firstOrFail()->load('status');
            $publication = ReviewPublication::whereKey($review->review_publication_id)->lockForUpdate()->firstOrFail();
            if ($review instanceof FranchiseListReview && $publication->currentId() === $review->id && $locked->isCompleted()) {
                throw ValidationException::withMessages(['review' => 'The current review of a completed franchise list cannot be deleted.']);
            }
            $review->delete();
        });
    }
}
