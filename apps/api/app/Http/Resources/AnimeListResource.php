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
            'user_id' => $this->user_id,
            'anime_id' => $this->anime_id,
            'status_id' => $this->status_id,
            'progress' => $this->progress,
            'score' => $this->score,
            'favorite' => (bool) $this->favorite,
            'is_public' => (bool) $this->is_public,
            'anime' => new AnimeResource($this->whenLoaded('anime')),
            'status' => $this->whenLoaded('status', fn () => [
                'id' => $this->status->id,
                'status' => $this->status->status,
            ]),
            'reviews' => $this->when(
                $this->relationLoaded('reviews') || $this->relationLoaded('publicReviews'),
                function () {
                    $reviews = $this->relationLoaded('publicReviews')
                        ? $this->publicReviews
                        : $this->reviews;

                    return $reviews->map(fn ($review) => [
                        'id' => $review->id,
                        'review' => $review->review,
                        'is_public' => (bool) $review->is_public,
                        'created_at' => $review->created_at,
                    ]);
                }
            ),
            'scores' => $this->whenLoaded('scores', fn () => $this->scores->map(fn ($score) => [
                'id' => $score->id,
                'score' => $score->score,
                'created_at' => $score->created_at,
            ])),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'username' => $this->user->username,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
