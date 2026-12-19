<?php

namespace App\Http\Resources;

use App\Models\AnimeList;
use App\Models\ChallengeEntry;
use App\Models\CharacterList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestReview = $this->relationLoaded('currentReview') ? $this->currentReview : null;
        $social = $latestReview ? [
            'review_comments_count' => (int) $latestReview->comments_count,
            'review_likes_count' => (int) $latestReview->likes_count,
            'review_viewer_liked' => (bool) $latestReview->viewer_liked,
            'review_viewer_saved' => (bool) $latestReview->viewer_favorited,
        ] : [];

        if ($this->resource instanceof ChallengeEntry) {
            return [
                'id' => $this->id, 'type' => 'challenge_entry',
                'user' => ['id' => $this->user->id, 'name' => $this->user->name, 'username' => $this->user->username, 'avatar' => $this->user->avatar],
                'challenge' => ['slug' => $this->challenge->slug, 'title' => $this->challenge->title, 'group_size' => $this->challenge->group_size],
                'picks' => $this->picks->map(fn ($pick) => [
                    'position' => $pick->position,
                    'characters' => CharacterResource::collection($pick->characters)->resolve(),
                ])->values(),
                'caption' => $this->caption, 'updated_at' => $this->updated_at,
            ];
        }

        if ($this->resource instanceof AnimeList) {
            $owner = $this->franchiseList->user;
            $franchise = $this->franchiseList->franchise;

            return [
                'id' => $this->id, 'type' => 'season_review_update', 'franchise_list_id' => $this->franchise_list_id,
                'user' => ['id' => $owner->id, 'name' => $owner->name, 'username' => $owner->username, 'avatar' => $owner->avatar],
                'franchise' => ['id' => $franchise->id, 'title' => $franchise->title, 'image' => $franchise->representative?->coverImageUrl()],
                'anime' => ['id' => $this->anime->id, 'title' => $this->anime->title, 'title_english' => $this->anime->title_english, 'type' => $this->anime->type, 'season_year' => $this->anime->season_year, 'image' => $this->anime->coverImageUrl()],
                'status' => $this->status ? ['id' => $this->status->id, 'status' => $this->status->status] : null,
                'score' => $this->score, 'progress' => $this->progress,
                'review' => $latestReview?->review, 'review_contains_spoilers' => (bool) $latestReview?->contains_spoilers, 'review_id' => $latestReview?->id, 'review_publication_id' => $latestReview?->review_publication_id,
                'version_number' => $latestReview?->version_number, 'updated_at' => $this->review_updated_at, ...$social,
            ];
        }

        if ($this->resource instanceof CharacterList) {
            return [
                'id' => $this->id, 'type' => 'character_review_update',
                'user' => ['id' => $this->user->id, 'name' => $this->user->name, 'username' => $this->user->username, 'avatar' => $this->user->avatar],
                'character' => new CharacterResource($this->character), 'score' => $this->score,
                'review' => $latestReview?->review, 'review_contains_spoilers' => (bool) $latestReview?->contains_spoilers, 'review_id' => $latestReview?->id, 'review_publication_id' => $latestReview?->review_publication_id,
                'version_number' => $latestReview?->version_number, 'updated_at' => $this->review_updated_at, ...$social,
            ];
        }

        return [
            'id' => $this->id,
            'favorites_count' => $this->when(isset($this->favorites_count), fn () => (int) $this->favorites_count),
            'viewer_favorited' => $this->when(isset($this->viewer_favorited), fn () => (bool) $this->viewer_favorited),
            'type' => 'franchise_list_update',
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'username' => $this->user->username,
                'avatar' => $this->user->avatar,
            ],
            'franchise' => $this->whenLoaded('franchise', fn () => [
                'id' => $this->franchise->id,
                'title' => $this->franchise->title,
                'image' => $this->franchise->relationLoaded('representative')
                    ? $this->franchise->representative?->coverImageUrl()
                    : null,
            ]),
            'status' => $this->whenLoaded('status', fn () => $this->status ? [
                'id' => $this->status->id,
                'status' => $this->status->status,
            ] : null),
            'score' => $this->effectiveScore(),
            'score_manual' => $this->scoreManual(),
            'progress' => $this->progress,
            'favorite' => (bool) $this->favorite,
            'review' => $latestReview?->review,
            'review_contains_spoilers' => (bool) $latestReview?->contains_spoilers,
            'review_id' => $latestReview?->id,
            'review_publication_id' => $latestReview?->review_publication_id,
            'version_number' => $latestReview?->version_number,
            ...$social,
            'updated_at' => $this->updated_at,
        ];
    }
}
