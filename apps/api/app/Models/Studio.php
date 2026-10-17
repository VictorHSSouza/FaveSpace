<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Studio extends Model
{
    protected $fillable = [
        'external_id',
        'source',
        'name',
        'is_animation_studio',
        'url',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'is_animation_studio' => 'boolean',
    ];

    public function animes(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'anime_studios')
            ->withPivot('is_main')
            ->withTimestamps();
    }
}
