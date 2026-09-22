<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CharacterImage extends Model
{
    protected $fillable = [
        'character_id',
        'image_url',
    ];

    public function character()
    {
        return $this->belongsTo(Character::class);
    }
}
