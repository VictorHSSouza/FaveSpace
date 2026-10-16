<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reviews = $this->relationLoaded('publicReviews')
            ? $this->publicReviews
            : ($this->relationLoaded('reviews')
                ? $this->reviews->where('is_public', true)
                : collect());

        $latestReview = $reviews->sortByDesc('created_at')->first();

        return [
            'id' => $this->id,
            'type' => 'anime_list_update',
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'username' => $this->user->username,
            ],
            'anime' => new AnimeResource($this->whenLoaded('anime')),
            'status' => $this->whenLoaded('status', fn () => [
                'id' => $this->status->id,
                'status' => $this->status->status,
            ]),
            'score' => $this->score,
            'progress' => $this->progress,
            'favorite' => (bool) $this->favorite,
            'review' => $latestReview?->review,
            'updated_at' => $this->updated_at,
        ];
    }
}
