<?php

namespace App\Http\Resources;

use App\Models\FranchiseListReview;
use App\Models\ReviewComment;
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
            default => 'comment',
        };
        $reviewKind = $target instanceof ReviewComment
            ? ($target->franchise_list_review_id !== null ? 'franchise' : 'anime')
            : ($target instanceof FranchiseListReview ? 'franchise' : 'anime');
        $reviewId = $target instanceof ReviewComment
            ? ($target->franchise_list_review_id ?? $target->anime_list_review_id)
            : $target?->id;

        return [
            'id' => $this->id, 'type' => $type, 'saved_at' => $this->created_at,
            'target' => $target ? [
                'id' => $target->id,
                'text' => $target instanceof ReviewComment ? $target->body : $target->review,
                'contains_spoilers' => $target instanceof ReviewComment ? $target->contains_spoilers : false,
                'review_kind' => $reviewKind,
                'review_id' => $reviewId,
            ] : null,
        ];
    }
}
