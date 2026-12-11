<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de tier list salvo pela pessoa (só os tiers, sem os itens). */
class TierTemplate extends Model
{
    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'name', 'tiers'];

    protected $hidden = ['user_id'];

    protected function casts(): array
    {
        return ['tiers' => 'array'];
    }
}
