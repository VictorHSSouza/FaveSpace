<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FranchiseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $root = $this->resource['root'];

        return [
            'id' => $root->id,
            'franchise_id' => $root->franchise_id ?? $root->id,
            'title' => $root->title,
            'title_english' => $root->title_english,
            'title_japanese' => $root->title_japanese,
            'synopsis' => $root->synopsis,
            'image' => $root->coverImageUrl(),
            'source' => $root->source,
            'seasons_count' => $this->resource['seasons_count'],
            'episodes_total' => $this->resource['episodes_total'],
            'score_average' => $this->resource['score_average'],
            'popularity_max' => $this->resource['popularity_max'],
            'start_date' => $this->resource['start_date'],
            'end_date' => $this->resource['end_date'],
            'year_start' => $this->resource['year_start'],
            'year_end' => $this->resource['year_end'],
            'is_adult' => $this->resource['is_adult'],
            'genres' => $this->resource['genres'],
            'tags' => $this->resource['tags'],
            'studios' => $this->resource['studios'],
            'seasons' => $this->when(
                array_key_exists('seasons', $this->resource),
                fn () => AnimeResource::collection($this->resource['seasons'])
            ),
        ];
    }
}
