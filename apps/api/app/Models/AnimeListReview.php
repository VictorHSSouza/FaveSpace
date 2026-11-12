<?php

namespace App\Models;

use App\Models\Concerns\HasReviewInteractions;
use App\Models\Concerns\HasVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnimeListReview extends Model
{
    use HasFactory;
    use HasReviewInteractions;
    use HasVisibility;

    protected $fillable = ['anime_list_id', 'review', 'is_public', 'visibility'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'hidden_at' => 'datetime',
        ];
    }

    public function animeList()
    {
        return $this->belongsTo(AnimeList::class);
    }
}
