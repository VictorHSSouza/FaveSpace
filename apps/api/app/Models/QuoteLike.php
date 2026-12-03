<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteLike extends Model
{
    protected $fillable = ['character_quote_id', 'user_id'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(CharacterQuote::class, 'character_quote_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
