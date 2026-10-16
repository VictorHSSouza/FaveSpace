<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnimeListReview extends Model
{
    use HasFactory;

    protected $fillable = ['anime_list_id', 'review'];

    public function animeList()
    {
        return $this->belongsTo(AnimeList::class);
    }
}
