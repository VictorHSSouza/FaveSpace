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

        $latestReview = $this->relationLoaded('latestPublicReview')
            ? $this->latestPublicReview
            : $reviews->sortByDesc('created_at')->first();

        return [
            'id' => $this->id,
            'favorites_count' => $this->when(isset($this->favorites_count), fn () => (int) $this->favorites_count),
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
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
            'review_id' => $latestReview?->id,
            'review_kind' => $latestReview ? 'franchise' : null,
            'updated_at' => $this->updated_at,
        ];
    }
}
