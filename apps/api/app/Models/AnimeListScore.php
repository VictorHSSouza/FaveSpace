<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnimeListScore extends Model
{
    use HasFactory;

    protected $fillable = [
        'anime_list_id',
        'score',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
        ];
    }

    public function animeList(): BelongsTo
    {
        return $this->belongsTo(AnimeList::class);
    }
}
