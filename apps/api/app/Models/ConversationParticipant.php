<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationParticipant extends Model
{
    public const ACTIVE = 'active';

    public const REQUEST = 'request';

    public const DECLINED = 'declined';

    protected $fillable = ['conversation_id', 'user_id', 'state', 'last_read_message_id'];

    protected function casts(): array
    {
        return ['last_read_message_id' => 'integer', 'last_pushed_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
