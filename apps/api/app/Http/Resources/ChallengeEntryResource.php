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
            'picks' => $this->whenLoaded('picks', fn () => $this->picks->map(fn ($pick) => [
                'position' => $pick->position,
                'group_key' => $pick->group_key,
                'characters' => CharacterResource::collection($pick->characters)->resolve(),
            ])->values()),
        ];
    }
}
