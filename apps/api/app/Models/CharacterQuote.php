<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CharacterQuote extends Model
{
    protected $fillable = ['character_id', 'text', 'language', 'is_spoiler'];

    protected function casts(): array
    {
        return ['is_spoiler' => 'boolean'];
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
