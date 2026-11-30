<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TierSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(PersonalTier::class)->orderBy('rank');
    }
}
