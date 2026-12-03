<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CharacterQuote extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $fillable = ['character_id', 'text', 'language', 'is_spoiler', 'status', 'submitted_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['is_spoiler' => 'boolean', 'reviewed_at' => 'datetime'];
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(QuoteLike::class);
    }

    /** Só as aprovadas aparecem para todo mundo. */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('character_quotes.status', 'approved');
    }

    /** Total de curtidas (de contas ativas) e se o leitor curtiu. */
    public function scopeWithLikeState(Builder $query, User $viewer): Builder
    {
        return $query->withCount(['likes' => fn (Builder $likes) => $likes->whereHas('user', fn (Builder $users) => $users->active())])
            ->withExists(['likes as viewer_liked' => fn (Builder $likes) => $likes->where('user_id', $viewer->id)]);
    }
}
