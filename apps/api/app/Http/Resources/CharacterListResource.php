<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CharacterListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'character_id' => $this->character_id, 'score' => $this->score,
            'visibility' => $this->visibility, 'is_public' => $this->is_public, 'tier_id' => $this->tier_id, 'tier_mode' => $this->tier_mode, 'tier_position' => (int) $this->tier_position,
            'tier' => $this->whenLoaded('tier'), 'character' => new CharacterResource($this->whenLoaded('character')),
            'review_publication_id' => $this->whenLoaded('reviewPublication', fn () => $this->reviewPublication?->id),
            'history_visibility' => $this->whenLoaded('reviewPublication', fn () => $this->reviewPublication?->history_visibility),
            'reviews' => $this->whenLoaded('reviews', fn () => $this->reviews->map(fn ($review) => [
                'id' => $review->id, 'review' => $review->review, 'contains_spoilers' => (bool) $review->contains_spoilers, 'visibility' => $review->visibility, 'review_publication_id' => $review->review_publication_id, 'version_number' => (int) $review->version_number, 'is_current' => (bool) $review->is_current,
                'comments_count' => (int) $review->comments_count, 'likes_count' => (int) $review->likes_count, 'shares_count' => (int) $review->shares_count, 'viewer_favorited' => (bool) $review->viewer_favorited, 'viewer_liked' => (bool) $review->viewer_liked, 'favorite_id' => $review->favorite_id, 'created_at' => $review->created_at,
            ])), 'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
