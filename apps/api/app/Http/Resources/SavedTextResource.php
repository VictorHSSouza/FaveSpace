<?php

namespace App\Http\Resources;

use App\Models\ReviewComment;
use App\Services\ReviewMentions;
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
            $this->character_list_review_id !== null => 'character_review',
            default => 'comment',
        };

        return [
            'id' => $this->id, 'type' => $type, 'saved_at' => $this->created_at,
            'target' => $target ? [
                'id' => $target->id,
                ...($target instanceof ReviewComment ? [] : [
                    'review_publication_id' => $target->review_publication_id, 'version_number' => (int) $target->version_number, 'is_current' => (bool) $target->is_current,
                ]),
                'text' => $target instanceof ReviewComment ? ReviewMentions::plain($target->body, $request->user()) : $target->review,
                'contains_spoilers' => (bool) $target->contains_spoilers,
            ] : null,
        ];
    }
}
