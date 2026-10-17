<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    protected $fillable = [
        'external_id',
        'source',
        'name',
        'description',
        'category',
        'is_general_spoiler',
        'is_adult',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'is_general_spoiler' => 'boolean',
        'is_adult' => 'boolean',
    ];

    public function animes(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'anime_tags')
            ->withPivot(['rank', 'is_media_spoiler'])
            ->withTimestamps();
    }
}
