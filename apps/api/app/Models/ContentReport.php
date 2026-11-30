<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentReport extends Model
{
    protected $fillable = ['user_id', 'reason', 'status', 'original_target_type', 'original_target_id', 'franchise_list_review_id', 'anime_list_review_id', 'character_list_review_id', 'review_comment_id'];

    protected $appends = ['target_type', 'target_id', 'target'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'original_target_id' => 'integer'];
    }

    public function franchiseListReview(): BelongsTo
    {
        return $this->belongsTo(FranchiseListReview::class);
    }

    public function characterListReview(): BelongsTo
    {
        return $this->belongsTo(CharacterListReview::class);
    }

    public function animeListReview(): BelongsTo
    {
        return $this->belongsTo(AnimeListReview::class);
    }

    public function reviewComment(): BelongsTo
    {
        return $this->belongsTo(ReviewComment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    public function resolvedTarget(): ?Model
    {
        return match (true) {
            $this->franchise_list_review_id !== null => $this->franchiseListReview,
            $this->anime_list_review_id !== null => $this->animeListReview,
            $this->character_list_review_id !== null => $this->characterListReview,
            $this->review_comment_id !== null => $this->reviewComment,
            default => null,
        };
    }

    public function getTargetTypeAttribute(): string
    {
        return $this->original_target_type;
    }

    public function getTargetIdAttribute(): int
    {
        return $this->original_target_id;
    }

    public function getTargetAttribute(): ?Model
    {
        return $this->resolvedTarget();
    }
}
