<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O Top de uma pessoa num desafio. */
class ChallengeEntry extends Model
{
    protected $fillable = ['challenge_id', 'user_id', 'visibility', 'caption'];

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function picks(): HasMany
    {
        return $this->hasMany(ChallengePick::class)->orderBy('position');
    }
}
