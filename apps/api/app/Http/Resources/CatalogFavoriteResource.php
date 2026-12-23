<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\FranchiseList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogFavoriteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $target = $this->resource->target();
        $type = match (true) {
            $this->anime_id !== null => 'anime', $this->franchise_id !== null => 'franchise', $this->character_id !== null => 'character', default => 'list'
        };
        $franchise = $target instanceof FranchiseList ? $target->franchise : ($target instanceof Franchise ? $target : null);

        return [
            'id' => $this->id, 'type' => $type, 'folder_id' => $this->folder_id, 'created_at' => $this->created_at,
            'target' => $target ? [
                'id' => $target->id,
                'title' => match (true) {
                    $target instanceof Anime => $target->title, $target instanceof Character => $target->name, default => $franchise?->title
                },
                'title_english' => match (true) {
                    $target instanceof Character => null,
                    $target instanceof Anime => $target->title_english,
                    default => $franchise?->title_english ?? $franchise?->representative?->title_english,
                },
                'image' => match (true) {
                    $target instanceof Anime => $target->coverImageUrl(), $target instanceof Character => $target->image, default => $franchise?->representative?->coverImageUrl()
                },
                ...($target instanceof Character ? ['origin_title' => $target->origin_title, 'origin_title_english' => $target->origin_title_english] : []),
                'viewer_score' => $this->viewer_score,
                'favorites_count' => (int) $target->favorites_count,
                'viewer_favorited' => (bool) $target->viewer_favorited,
            ] : null,
        ];
    }
}
