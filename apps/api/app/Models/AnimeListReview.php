<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnimeListReview extends Model
{
    use HasFactory;

    protected $fillable = ['anime_list_id', 'review', 'is_public'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    public function animeList()
    {
        return $this->belongsTo(AnimeList::class);
    }
}
