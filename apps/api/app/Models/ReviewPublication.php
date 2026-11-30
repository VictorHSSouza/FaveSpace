<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReviewPublication extends Model
{
    use HasFactory;

    protected $fillable = ['character_list_id', 'current_character_review_id', 'franchise_list_id', 'anime_list_id', 'current_franchise_review_id', 'current_anime_review_id', 'history_visibility'];

    public function currentId(): ?int
    {
        return $this->current_franchise_review_id ?? $this->current_anime_review_id ?? $this->current_character_review_id;
    }
}
