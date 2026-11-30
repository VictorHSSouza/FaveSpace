<?php

namespace App\Models\Concerns;

use App\Models\AnimeListReview;
use App\Models\CharacterList;
use App\Models\CharacterListReview;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\ReviewPublication;
use Illuminate\Database\Eloquent\Relations\HasOne;

trait HasReviewPublication
{
    public static function bootHasReviewPublication(): void
    {
        static::created(function ($list): void {
            $parent = ($list instanceof FranchiseList || $list instanceof CharacterList) ? $list : $list->franchiseList;
            $list->reviewPublication()->create(['history_visibility' => $parent->visibility ?? 'private']);
        });
    }

    public function reviewPublication(): HasOne
    {
        return $this->hasOne(ReviewPublication::class, $this instanceof CharacterList ? 'character_list_id' : ($this instanceof FranchiseList ? 'franchise_list_id' : 'anime_list_id'));
    }

    public function currentReview(): HasOne
    {
        return $this->hasOne($this instanceof CharacterList ? CharacterListReview::class : ($this instanceof FranchiseList ? FranchiseListReview::class : AnimeListReview::class))->current();
    }
}
