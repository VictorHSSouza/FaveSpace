<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CloseFriendMembership extends Model
{
    use HasFactory;

    protected $fillable = ['owner_id', 'member_id', 'follow_id', 'accepted_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function scopeAvailableTo(Builder $query, User $viewer): Builder
    {
        return $query->whereHas('owner', fn ($users) => $users->active())->whereHas('member', fn ($users) => $users->active())
            ->whereNotIn('owner_id', $viewer->blockedUserIds())->whereNotIn('member_id', $viewer->blockedUserIds());
    }
}
