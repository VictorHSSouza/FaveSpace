<?php

namespace App\Http\Resources;

use App\Models\ChallengeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ChallengeEntry
 */
class ChallengeEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'caption' => $this->caption,
            'visibility' => $this->visibility,
            'updated_at' => $this->updated_at,
            'challenge' => $this->whenLoaded('challenge', fn () => [
                'id' => $this->challenge->id, 'slug' => $this->challenge->slug, 'title' => $this->challenge->title,
                'group_size' => $this->challenge->group_size, 'max_picks' => $this->challenge->max_picks,
                'is_open' => $this->challenge->isOpen(),
            ]),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id, 'name' => $this->user->name, 'username' => $this->user->username, 'avatar' => $this->user->avatar,
            ]),
            'picks' => $this->whenLoaded('picks', fn () => $this->picks->map(fn ($pick) => [
                'position' => $pick->position,
                'group_key' => $pick->group_key,
                'characters' => CharacterResource::collection($pick->characters)->resolve(),
            ])->values()),
        ];
    }
}
