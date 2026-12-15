<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'sender_id', 'body', 'attachment_type', 'attachment_id', 'attachment_key'];

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime', 'hidden_at' => 'datetime', 'attachment_id' => 'integer'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** Apagada por quem enviou ou escondida pela moderação: o texto não aparece. */
    public function isGone(): bool
    {
        return $this->deleted_at !== null || $this->hidden_at !== null;
    }
}
