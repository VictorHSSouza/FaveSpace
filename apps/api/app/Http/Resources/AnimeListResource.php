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
                $this->relationLoaded('reviews') || $this->relationLoaded('publicReviews'),
                function () {
                    $reviews = $this->relationLoaded('publicReviews')
                        ? $this->publicReviews
                        : $this->reviews;

                    return $reviews->map(fn ($review) => [
                        'id' => $review->id,
                        'review' => $review->review,
                        ...(isset($review->viewer_favorited) ? [
                            'viewer_favorited' => (bool) $review->viewer_favorited,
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
