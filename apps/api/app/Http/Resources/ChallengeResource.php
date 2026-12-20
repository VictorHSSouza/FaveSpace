<?php

namespace App\Http\Resources;

use App\Models\Challenge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Challenge
 */
class ChallengeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'group_size' => $this->group_size,
            'max_picks' => $this->max_picks,
            'scope' => $this->scope,
            'status' => $this->status,
            'featured' => $this->featured,
            'is_open' => $this->isOpen(),
            'rejection_reason' => $this->when($request->user()?->can('challenges.manage') ?? false, fn () => $this->rejection_reason),
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'entries_count' => $this->whenCounted('entries'),
            'following_votes' => $this->when(isset($this->following_votes_count), fn () => (int) $this->following_votes_count),
            'leaders' => $this->when($this->resource->hasAttribute('leaders'), fn () => $this->leaders),
            'viewer_participated' => $this->when(isset($this->viewer_participated), fn () => (bool) $this->viewer_participated),
            'suggested_by' => $this->whenLoaded('suggester', fn () => $this->suggester ? [
                'id' => $this->suggester->id, 'name' => $this->suggester->name, 'username' => $this->suggester->username,
            ] : null),
            'viewer_entry' => $this->when($this->relationLoaded('viewerEntry'), fn () => $this->viewerEntry
                ? new ChallengeEntryResource($this->viewerEntry)
                : null),
            'created_at' => $this->created_at,
        ];
    }
}
