<?php

namespace App\Http\Resources;

use App\Models\Anime;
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
            $this->anime_id !== null => 'anime', $this->franchise_id !== null => 'franchise', default => 'list'
        };
        $franchise = $target instanceof FranchiseList ? $target->franchise : ($target instanceof Franchise ? $target : null);

        return [
            'id' => $this->id, 'type' => $type, 'folder_id' => $this->folder_id, 'created_at' => $this->created_at,
            'target' => $target ? [
                'id' => $target->id,
                'title' => $target instanceof Anime ? $target->title : $franchise?->title,
                'image' => $target instanceof Anime ? $target->coverImageUrl() : $franchise?->representative?->coverImageUrl(),
                'favorites_count' => (int) $target->favorites_count,
                'viewer_favorited' => (bool) $target->viewer_favorited,
            ] : null,
        ];
    }
}
