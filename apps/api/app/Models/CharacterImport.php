<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CharacterImport extends Model
{
    protected $fillable = [
        'name',
        'last_imported',
        'last_character_page',
    ];
}
