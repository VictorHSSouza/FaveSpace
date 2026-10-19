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
            'type' => 'franchise_list_update',
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'username' => $this->user->username,
            ],
            'franchise' => $this->whenLoaded('franchise', fn () => [
                'id' => $this->franchise->id,
                'title' => $this->franchise->title,
                'image' => $this->franchise->relationLoaded('representative')
                    ? $this->franchise->representative?->coverImageUrl()
                    : null,
            ]),
            'status' => $this->whenLoaded('status', fn () => $this->status ? [
                'id' => $this->status->id,
                'status' => $this->status->status,
            ] : null),
            'score' => $this->effectiveScore(),
            'score_manual' => $this->scoreManual(),
            'progress' => $this->progress,
            'favorite' => (bool) $this->favorite,
            'review' => $latestReview?->review,
            'updated_at' => $this->updated_at,
        ];
    }
}
