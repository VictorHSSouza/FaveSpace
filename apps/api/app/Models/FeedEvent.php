<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Algo que aconteceu e pode subir no feed (ver App\Services\FeedEvents). `subject_type` é
 * franchise, season, character ou challenge, e `subject_id` aponta a entrada da biblioteca ou do
 * desafio; quem pode ver é decidido por ela na hora de ler.
 */
class FeedEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'kind', 'subject_type', 'subject_id', 'franchise_id', 'character_id', 'score', 'occurred_at'];

    protected function casts(): array
    {
        return ['score' => 'float', 'occurred_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
