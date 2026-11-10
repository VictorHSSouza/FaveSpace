<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommunityReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'kind' => 'franchise', 'review' => $this->review,
            'is_public' => (bool) $this->is_public, 'created_at' => $this->created_at,
            'list_id' => $this->franchise_list_id,
            'user' => new UserProfileResource($this->franchiseList->user),
            'comments_count' => (int) $this->comments_count,
            'likes_count' => (int) $this->likes_count, 'shares_count' => (int) $this->shares_count,
            'viewer_favorited' => (bool) $this->viewer_favorited, 'favorite_id' => $this->favorite_id,
        ];
    }
}
