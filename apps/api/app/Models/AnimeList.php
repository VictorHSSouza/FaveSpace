<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnimeList extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'user_id',
        'anime_id',
        'progress',
        'score',
        'favorite',
        'is_public',
        'status_id',
    ];

    protected function casts(): array
    {
        return [
            'favorite' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function anime()
    {
        return $this->belongsTo(Anime::class);
    }

    public function status()
    {
        return $this->belongsTo(AnimeListStatus::class, 'status_id');
    }

    public function reviews()
    {
        return $this->hasMany(AnimeListReview::class);
    }
}
