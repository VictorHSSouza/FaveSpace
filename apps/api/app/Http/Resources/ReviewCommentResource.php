<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewCommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'parent_id' => $this->parent_id, 'body' => $this->body,
            'contains_spoilers' => $this->contains_spoilers,
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
            'favorite_id' => $this->when(isset($this->viewer_favorited), fn () => $this->favorite_id),
            // Pessoas marcadas (`<@id>` no texto) que quem lê pode ver.
            'mentions' => $this->whenLoaded('mentionedUsers', fn () => $this->mentionedUsers->map(fn ($person) => [
                'id' => $person->id, 'name' => $person->name, 'username' => $person->username, 'avatar' => $person->avatar,
            ])->values()),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'username' => $this->user->username, 'avatar' => $this->user->avatar]),
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
