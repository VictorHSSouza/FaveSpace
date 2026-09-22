<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Anime extends Model
{
    protected $fillable = [
        'mal_id',
        'title',
        'title_english',
        'title_japanese',
        'type',
        'episodes',
        'status',
        'score',
        'synopsis',
        'image',
        'source',
    ];

    protected $casts = [
        'score' => 'float',
        'episodes' => 'integer',
    ];

    public function genres()
    {
        return $this->belongsToMany(Genre::class, 'anime_genre', 'anime_id', 'genre_id')->withTimestamps();
    }
}
