<?php

namespace App\Http\Resources;

use App\Models\AnimeListReview;
use App\Models\CharacterListReview;
use App\Models\FranchiseListReview;
use App\Models\ReviewComment;
use App\Services\ReviewMentions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavedTextResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $target = $this->resource->target();
        $type = match (true) {
            $this->franchise_list_review_id !== null => 'franchise_review',
            $this->anime_list_review_id !== null => 'anime_review',
            $this->character_list_review_id !== null => 'character_review',
            default => 'comment',
        };

        return [
            'id' => $this->id, 'type' => $type, 'saved_at' => $this->created_at,
            'target' => $target ? [
                'id' => $target->id,
                ...($target instanceof ReviewComment ? [] : [
                    'review_publication_id' => $target->review_publication_id, 'version_number' => (int) $target->version_number, 'is_current' => (bool) $target->is_current,
                    'created_at' => $target->created_at,
                    'likes_count' => (int) $target->likes_count, 'comments_count' => (int) $target->comments_count,
                    ...$this->context($target),
                ]),
                'text' => $target instanceof ReviewComment ? ReviewMentions::plain($target->body, $request->user()) : $target->review,
                'contains_spoilers' => (bool) $target->contains_spoilers,
            ] : null,
        ];
    }

    /**
     * Quem escreveu, sobre o quê e com que nota. A nota é a de hoje: versões antigas saem sem ela.
     *
     * @return array<string, mixed>
     */
    private function context(FranchiseListReview|AnimeListReview|CharacterListReview $review): array
    {
        if ($review instanceof CharacterListReview) {
            $owner = $review->characterList->user;
            $character = $review->characterList->character;
            $score = $review->characterList->score;
            $franchiseId = null;
            $subject = ['id' => $character->id, 'title' => $character->name, 'title_english' => null, 'image' => $character->image];
        } else {
            $season = $review instanceof AnimeListReview ? $review->animeList : null;
            $list = $season ? $season->franchiseList : $review->franchiseList;
            $owner = $list->user;
            $score = $season ? $season->score : $list->effectiveScore();
            $franchiseId = $list->franchise_id;
            $representative = $list->franchise->representative;
            $work = $season ? $season->anime : $list->franchise;
            $subject = [
                'id' => $work->id, 'title' => $work->title,
                'title_english' => $work->title_english ?? ($season ? null : $representative?->title_english),
                'image' => $season?->anime->coverImageUrl() ?? $representative?->coverImageUrl(),
            ];
        }

        return [
            'user' => ['id' => $owner->id, 'name' => $owner->name, 'username' => $owner->username, 'avatar' => $owner->avatar],
            'franchise_id' => $franchiseId,
            'subject' => $subject,
            'score' => $review->is_current && $score !== null ? (float) $score : null,
        ];
    }
}
