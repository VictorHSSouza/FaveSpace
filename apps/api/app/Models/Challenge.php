<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Challenge extends Model
{
    public const STATUSES = ['suggested', 'active', 'closed', 'rejected'];

    protected $fillable = [
        'slug', 'title', 'description', 'group_size', 'max_picks', 'scope', 'status', 'featured',
        'starts_at', 'ends_at', 'seed_key', 'created_by', 'suggested_by', 'reviewed_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'group_size' => 'integer',
            'max_picks' => 'integer',
            'scope' => 'array',
            'featured' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'announced_at' => 'datetime',
            'reminded_at' => 'datetime',
            'results_notified_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ChallengeEntry::class);
    }

    public function suggester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suggested_by');
    }

    /** Desafios que qualquer pessoa vê: abertos e encerrados. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereIn('status', ['active', 'closed']);
    }

    /** Ainda recebe votos: ativo e dentro das datas. */
    public function isOpen(): bool
    {
        return $this->status === 'active'
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    /** Ids das franquias a que o desafio se limita (vazio = catálogo inteiro). */
    public function franchiseScope(): array
    {
        return array_values(array_filter(array_map('intval', $this->scope['franchise_ids'] ?? [])));
    }
}
