<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FranchiseListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'tier_id' => $this->tier_id, 'tier_mode' => $this->tier_mode, 'tier_position' => (int) $this->tier_position, 'tier' => $this->whenLoaded('tier'),
            'id' => $this->id,
            'favorites_count' => $this->when(isset($this->favorites_count), fn () => (int) $this->favorites_count),
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
            'user_id' => $this->user_id,
            'franchise_id' => $this->franchise_id,
            'status_id' => $this->status_id,
            'progress' => $this->progress,
            'score' => $this->effectiveScore(),
            'score_manual' => $this->scoreManual(),
            'favorite' => (bool) $this->favorite,
            'is_public' => (bool) $this->is_public, 'visibility' => $this->visibility,
            'needs_review' => $this->when($this->relationLoaded('status') && $this->relationLoaded('reviewPublication'), fn () => $this->isCompleted() && $this->reviewPublication?->currentId() === null),
            'franchise' => $this->whenLoaded('franchise', fn () => [
                'id' => $this->franchise->id,
                'title' => $this->franchise->title,
                'title_english' => $this->franchise->title_english,
                'representative_anime_id' => $this->franchise->representative_anime_id,
                'genres' => $this->when(
                    $this->franchise->relationLoaded('representative') && ($this->franchise->representative?->relationLoaded('genres') ?? true),
                    fn () => $this->franchise->representative?->genres->map(fn ($genre) => $genre->only(['id', 'external_id', 'name', 'slug']))->values() ?? [],
                ),
                'image' => $this->franchise->relationLoaded('representative')
                    ? $this->franchise->representative?->coverImageUrl()
                    : null,
            ]),
            'status' => $this->whenLoaded('status', fn () => $this->status ? [
                'id' => $this->status->id,
                'status' => $this->status->status,
            ] : null),
            'reviews' => $this->when(
                $this->relationLoaded('reviews'),
                function () {
                    $reviews = $this->reviews;

                    return $reviews->map(fn ($review) => [
                        'id' => $review->id, 'visibility' => $review->visibility,
                        'review_publication_id' => $review->review_publication_id, 'version_number' => (int) $review->version_number, 'is_current' => (bool) $review->is_current,
                        'review' => $review->review,
                        'contains_spoilers' => (bool) $review->contains_spoilers,
                        ...(isset($review->viewer_favorited) ? [
                            'viewer_favorited' => (bool) $review->viewer_favorited,
                            'viewer_liked' => (bool) $review->viewer_liked,
                            'favorite_id' => $review->favorite_id,
                        ] : []),
                        'is_public' => (bool) $review->is_public,
                        'comments_count' => (int) $review->comments_count,
                        'likes_count' => (int) $review->likes_count,
                        'shares_count' => (int) $review->shares_count,
                        'created_at' => $review->created_at,
                    ]);
                }
            ),
            'scores' => $this->whenLoaded('scores', fn () => $this->scores->map(fn ($score) => [
                'id' => $score->id,
                'score' => $score->score,
                'created_at' => $score->created_at,
            ])),
            'seasons' => AnimeListResource::collection($this->whenLoaded('seasons', fn () => $this->seasonsByPremiere())),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'review_publication_id' => $this->whenLoaded('reviewPublication', fn () => $this->reviewPublication?->id),
            'history_visibility' => $this->whenLoaded('reviewPublication', fn () => $this->reviewPublication?->history_visibility),
            'started_at' => $this->started_at?->toDateString(),
            'completed_at' => $this->completed_at?->toDateString(),
            // A hora é só de quem concluiu: as outras pessoas veem o dia.
            'completed_time' => $this->when($request->user()?->id === $this->user_id, fn () => $this->completionInstant()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Temporadas pela estreia (sem data por último), para a página agrupar por tipo nessa ordem.
     * Sem os animes carregados (listagens), mantém a ordem da consulta para não buscar um a um.
     */
    private function seasonsByPremiere(): Collection
    {
        // A temporada precisa saber de quem é (AnimeListResource), sem consultar de novo.
        $this->seasons->each->setRelation('franchiseList', $this->resource);

        if ($this->seasons->contains(fn ($season) => ! $season->relationLoaded('anime'))) {
            return $this->seasons;
        }

        return $this->seasons->sortBy([
            fn ($a, $b) => ($a->anime?->start_date?->toDateString() ?? '9999-12-31') <=> ($b->anime?->start_date?->toDateString() ?? '9999-12-31'),
            fn ($a, $b) => $a->anime_id <=> $b->anime_id,
        ])->values();
    }
}
