<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Denúncia de um perfil, com a cópia de como ele estava quando foi denunciado. */
class UserReport extends Model
{
    public const CATEGORIES = ['photo', 'name', 'bio', 'spam', 'other'];

    protected $fillable = ['user_id', 'reported_user_id', 'category', 'reason', 'status', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }
}
