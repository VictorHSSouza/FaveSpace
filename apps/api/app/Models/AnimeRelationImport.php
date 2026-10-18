<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnimeRelationImport extends Model
{
    protected $fillable = [
        'name',
        'last_imported',
    ];
}
