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
            'about' => $this->about, 'birth_date' => $this->birth_date?->toDateString(),
            'gender' => $this->gender, 'age' => $this->age, 'blood_type' => $this->blood_type,
            'favourites' => $this->favourites, 'url' => $this->url,
            'image' => $this->image,
        ];
    }
}
