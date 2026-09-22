<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CharacterNickname extends Model
{
    protected $fillable = [
        'character_id',
        'nickname',
    ];

    public function character()
    {
        return $this->belongsTo(Character::class);
    }
}
