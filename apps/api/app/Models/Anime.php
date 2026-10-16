<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Anime extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id',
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
        'external_id' => 'integer',
        'mal_id' => 'integer',
    ];

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    public function genres()
    {
        return $this->belongsToMany(Genre::class, 'anime_genre', 'anime_id', 'genre_id')->withTimestamps();
    }

    public function characters()
    {
        return $this->belongsToMany(Character::class, 'anime_character', 'anime_id', 'character_id')->withTimestamps()->withPivot('role');
    }
}
