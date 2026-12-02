<?php

namespace App\Models;

use App\Services\AudienceAccess;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Tops que o leitor pode ver: desafio publicado, autor ativo e sem bloqueio, e a
     * audiência escolhida (o próprio autor sempre vê).
     */
    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        $query->whereHas('challenge', fn (Builder $challenges) => $challenges->published())
            ->whereHas('user', fn (Builder $users) => $users->active())
            ->whereNotIn('challenge_entries.user_id', $viewer->blockedUserIds());

        return AudienceAccess::constrain($query, $viewer, 'challenge_entries.visibility', 'challenge_entries.user_id');
    }

    public function picks(): HasMany
    {
        return $this->hasMany(ChallengePick::class)->orderBy('position');
    }
}
