<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnimeListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'tier_id' => $this->tier_id, 'tier_mode' => $this->tier_mode, 'tier_position' => (int) $this->tier_position, 'tier' => $this->whenLoaded('tier'),
            'id' => $this->id,
            'franchise_list_id' => $this->franchise_list_id,
            'anime_id' => $this->anime_id,
            'status_id' => $this->status_id,
            'progress' => $this->progress,
            'score' => $this->score,
            'anime' => new AnimeResource($this->whenLoaded('anime')),
            'status' => $this->whenLoaded('status', fn () => $this->status ? [
                'id' => $this->status->id,
                'status' => $this->status->status,
            ] : null),
            'reviews' => $this->when(
                $this->relationLoaded('reviews'),
                function () {
                    $reviews = $this->reviews;

                    return $reviews->map(fn ($review) => [
                        'id' => $review->id, 'visibility' => $review->visibility,
                        'review_publication_id' => $review->review_publication_id, 'version_number' => (int) $review->version_number, 'is_current' => (bool) $review->is_current,
                        'review' => $review->review,
                        'contains_spoilers' => (bool) $review->contains_spoilers,
                        ...(isset($review->viewer_favorited) ? [
                            'viewer_favorited' => (bool) $review->viewer_favorited,
                            'viewer_liked' => (bool) $review->viewer_liked,
                            'favorite_id' => $review->favorite_id,
                        ] : []),
                        'is_public' => (bool) $review->is_public,
                        'comments_count' => (int) $review->comments_count,
                        'likes_count' => (int) $review->likes_count,
                        'shares_count' => (int) $review->shares_count,
                        'created_at' => $review->created_at,
                    ]);
                }
            ),
            'scores' => $this->whenLoaded('scores', fn () => $this->scores->map(fn ($score) => [
                'id' => $score->id,
                'score' => $score->score,
                'created_at' => $score->created_at,
            ])),
            'review_publication_id' => $this->whenLoaded('reviewPublication', fn () => $this->reviewPublication?->id),
            'history_visibility' => $this->whenLoaded('reviewPublication', fn () => $this->reviewPublication?->history_visibility),
            'completed_at' => $this->completed_at?->toDateString(),
            // A hora é só de quem concluiu: as outras pessoas veem o dia.
            'completed_time' => $this->when(
                $this->relationLoaded('franchiseList') && $request->user()?->id === $this->franchiseList?->user_id,
                fn () => $this->completionInstant(),
            ),
            'review_updated_at' => $this->review_updated_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
