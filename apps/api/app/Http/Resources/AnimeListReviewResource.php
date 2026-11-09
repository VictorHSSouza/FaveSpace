<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnimeListReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'anime_list_id' => $this->anime_list_id,
            'review' => $this->review,
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
            'favorite_id' => $this->when(isset($this->viewer_favorited), fn () => $this->favorite_id),
            'is_public' => (bool) $this->is_public,
            'comments_count' => $this->whenCounted('comments'),
            'likes_count' => $this->when(isset($this->likes_count), fn () => (int) $this->likes_count),
            'shares_count' => $this->when(isset($this->shares_count), fn () => (int) $this->shares_count),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
