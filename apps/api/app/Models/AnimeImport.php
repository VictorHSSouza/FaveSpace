<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnimeImport extends Model
{
    protected $fillable = [
        'name',
        'last_page',
        'cursor_year',
        'cursor_phase',
        'cursor_status',
    ];
}
