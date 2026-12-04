<?php

namespace App\Models;

use App\Models\Concerns\HasReviewInteractions;
use App\Models\Concerns\HasVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CharacterListReview extends Model
{
    use HasReviewInteractions, HasVisibility;

    protected $fillable = ['character_list_id', 'review', 'visibility', 'is_public', 'contains_spoilers'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'contains_spoilers' => 'boolean', 'hidden_at' => 'datetime'];
    }

    public function characterList(): BelongsTo
    {
        return $this->belongsTo(CharacterList::class);
    }
}
