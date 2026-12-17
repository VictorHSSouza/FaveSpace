<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversa privada entre duas pessoas; `user_low_id` < `user_high_id`. Quando uma conta é apagada,
 * o lado dela fica vazio e a outra pessoa continua com a conversa.
 */
class Conversation extends Model
{
    protected $fillable = ['user_low_id', 'user_high_id', 'created_by', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function lowUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_low_id');
    }

    public function highUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_high_id');
    }

    /** A outra pessoa, ou null quando a conta dela foi apagada. */
    public function otherUserId(int $userId): ?int
    {
        return $this->user_low_id === $userId ? $this->user_high_id : $this->user_low_id;
    }

    public function includes(int $userId): bool
    {
        return $this->user_low_id === $userId || $this->user_high_id === $userId;
    }
}
