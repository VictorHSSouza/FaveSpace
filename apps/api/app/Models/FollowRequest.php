<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowRequest extends Model
{
    use HasFactory;

    protected $fillable = ['requester_id', 'target_id'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }

    public function scopeAvailableTo(Builder $query, User $viewer): Builder
    {
        return $query->whereHas('requester', fn ($users) => $users->active())->whereHas('target', fn ($users) => $users->active())
            ->whereNotIn('requester_id', $viewer->blockedUserIds())->whereNotIn('target_id', $viewer->blockedUserIds());
    }
}
