<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CharacterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'external_id' => $this->external_id, 'mal_id' => $this->mal_id,
            'source' => $this->source, 'name' => $this->name, 'name_kanji' => $this->name_kanji,
            ...DescriptionFields::for($this->resource, $request),
            'birth_date' => $this->birth_date?->toDateString(),
            'gender' => $this->gender, 'age' => $this->age, 'blood_type' => $this->blood_type,
            'favourites' => $this->favourites, 'url' => $this->url,
            'image' => $this->image,
            'favorites_count' => $this->when(isset($this->favorites_count), fn () => (int) $this->favorites_count),
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
            $this->mergeWhen($this->resource->relationLoaded('visibleNicknames'), fn () => ['nicknames' => $this->resource->nicknameLabels()]),
            $this->mergeWhen(array_key_exists('matched_nickname', $this->resource->getAttributes()), fn () => ['matched_nickname' => $this->matched_nickname]),
            $this->mergeWhen(array_key_exists('origin_franchise_id', $this->resource->getAttributes()), fn () => [
                'origin_franchise_id' => $this->origin_franchise_id,
                'origin_title' => $this->origin_title,
                'origin_title_english' => $this->origin_title_english,
            ]),
        ];
    }
}
