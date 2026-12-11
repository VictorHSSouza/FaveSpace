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
        $franchise = $this->resource['franchise'];
        $representative = $this->resource['representative'];

        return [
            'id' => $franchise->id,
            'favorites_count' => $this->when(isset($franchise->favorites_count), fn () => (int) $franchise->favorites_count),
            'viewer_favorited' => $this->when(isset($franchise->viewer_favorited), fn () => (bool) $franchise->viewer_favorited),
            'franchise_id' => $franchise->id,
            'viewer_list_id' => $this->when(
                array_key_exists('viewer_list_id', $this->resource),
                fn () => $this->resource['viewer_list_id']
            ),
            'title' => $franchise->title ?? $representative?->title,
            'title_english' => $franchise->title_english ?? $representative?->title_english,
            'title_japanese' => $representative?->title_japanese,
            // A descrição da franquia é a do anime representante.
            ...DescriptionFields::for($representative, $request),
            'image' => $representative?->coverImageUrl(),
            'source' => $franchise->source,
            'representative_anime_id' => $franchise->representative_anime_id,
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
            'staff' => $this->when(
                isset($this->resource['staff']) && $this->resource['staff']->isNotEmpty(),
                fn () => $this->resource['staff']
            ),
            'related_franchises' => $this->when(
                array_key_exists('related_franchises', $this->resource),
                fn () => $this->resource['related_franchises']
            ),
            'seasons' => $this->when(
                array_key_exists('seasons', $this->resource),
                fn () => AnimeResource::collection($this->resource['seasons'])
            ),
        ];
    }
}
