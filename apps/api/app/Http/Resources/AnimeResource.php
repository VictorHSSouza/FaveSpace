<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnimeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'mal_id' => $this->mal_id,
            'title' => $this->title,
            'title_english' => $this->title_english,
            'title_japanese' => $this->title_japanese,
            'type' => $this->type,
            'episodes' => $this->episodes,
            'status' => $this->status,
            'score' => $this->score,
            'synopsis' => $this->synopsis,
            'image' => $this->image,
            'source' => $this->source,
        ];
    }
}
