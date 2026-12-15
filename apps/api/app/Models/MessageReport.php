<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageReport extends Model
{
    protected $fillable = ['user_id', 'message_id', 'message_original_id', 'reason', 'status', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array', 'resolved_at' => 'datetime', 'message_original_id' => 'integer'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
