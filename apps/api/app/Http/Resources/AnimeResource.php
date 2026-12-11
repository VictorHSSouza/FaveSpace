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
            'favorites_count' => $this->when(isset($this->favorites_count), fn () => (int) $this->favorites_count),
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
            'external_id' => $this->external_id,
            'mal_id' => $this->mal_id,
            'title' => $this->title,
            'title_english' => $this->title_english,
            'title_japanese' => $this->title_japanese,
            'type' => $this->type,
            'episodes' => $this->episodes,
            'status' => $this->status,
            'score' => $this->score,
            'popularity' => $this->popularity,
            ...DescriptionFields::for($this->resource, $request),
            'season' => $this->season,
            'season_year' => $this->season_year,
            'start_date' => $this->start_date?->toDateString(),
            // day, month ou year: quanto da estreia o catálogo conhece (nulo nos importados antes).
            'start_date_precision' => $this->start_date_precision,
            'end_date' => $this->end_date?->toDateString(),
            'is_adult' => $this->is_adult,
            'franchise_id' => $this->franchise_id,
            // Só nas temporadas de uma franquia (FranchiseService::markSpinOffs).
            'spin_off' => $this->when(isset($this->spin_off), fn () => (bool) $this->spin_off),
            'seasons_count' => $this->when(
                isset($this->seasons_count),
                fn () => (int) $this->seasons_count
            ),
            'image' => $this->whenLoaded('images', fn () => $this->coverImageUrl()),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($image) => [
                'type' => $image->type,
                'url' => $image->image_url,
            ])->values()),
            'source' => $this->source,
            'genres' => $this->whenLoaded('genres', fn () => $this->genres->map(fn ($genre) => [
                'id' => $genre->id,
                'external_id' => $genre->external_id,
                'name' => $genre->name,
                'slug' => $genre->slug,
            ])->values()),
            'studios' => $this->whenLoaded('studios', fn () => $this->studios->map(fn ($studio) => [
                'id' => $studio->id,
                'external_id' => $studio->external_id,
                'name' => $studio->name,
                'is_animation_studio' => $studio->is_animation_studio,
                'url' => $studio->url,
                'is_main' => (bool) $studio->pivot->is_main,
            ])->values()),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->where('is_adult', false)->values()->map(fn ($tag) => [
                'id' => $tag->id,
                'external_id' => $tag->external_id,
                'name' => $tag->name,
                'category' => $tag->category,
                'rank' => $tag->pivot->rank,
                'is_media_spoiler' => (bool) $tag->pivot->is_media_spoiler,
                'is_adult' => $tag->is_adult,
            ])->values()),
            'staff' => $this->whenLoaded('staff', fn () => $this->staff->map(fn ($member) => [
                'id' => $member->id,
                'external_id' => $member->external_id,
                'name' => $member->name,
                'role' => $member->pivot->role,
            ])->values()),
            'relations' => $this->whenLoaded('relatedAnimes', fn () => $this->relatedAnimes->map(fn ($related) => [
                'type' => $related->pivot->relation_type,
                'anime' => [
                    'id' => $related->id,
                    'external_id' => $related->external_id,
                    'title' => $related->title,
                    'image' => $related->relationLoaded('images')
                        ? $related->coverImageUrl()
                        : null,
                ],
            ])->values()),
        ];
    }
}
