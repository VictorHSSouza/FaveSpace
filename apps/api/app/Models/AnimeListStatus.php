<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnimeListStatus extends Model
{
    use HasFactory;
    
    protected $table = 'anime_list_status';
    protected $fillable = ['status'];

    public function animeLists()
    {
        return $this->hasMany(AnimeList::class, 'status_id');
    }
}
