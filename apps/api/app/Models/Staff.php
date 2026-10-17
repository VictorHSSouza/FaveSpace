<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Staff extends Model
{
    protected $table = 'staffs';

    protected $fillable = [
        'external_id',
        'mal_id',
        'source',
        'name',
        'url',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'mal_id' => 'integer',
    ];

    public function animes(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'anime_staffs')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function images(): HasMany
    {
        return $this->hasMany(StaffImage::class);
    }
}
