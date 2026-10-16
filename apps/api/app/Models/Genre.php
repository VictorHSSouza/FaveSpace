<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Genre extends Model
{
    protected $fillable = [
        'external_id',
        'mal_id',
        'source',
        'name',
        'slug',
        'description',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'mal_id' => 'integer',
    ];

    public function animes()
    {
        return $this->belongsToMany(Anime::class, 'anime_genre', 'genre_id', 'anime_id')->withTimestamps();
    }
}
