<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalTier extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['minimum_score' => 'float', 'rank' => 'integer', 'custom_order' => 'boolean'];
    }

    public function setting(): BelongsTo
    {
        return $this->belongsTo(TierSetting::class, 'tier_setting_id');
    }
}
