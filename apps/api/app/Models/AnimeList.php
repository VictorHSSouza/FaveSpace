<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnimeList extends Model
{
    use HasFactory;

    protected $fillable = [
        'franchise_list_id',
        'anime_id',
        'progress',
        'score',
        'status_id',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'progress' => 'integer',
        ];
    }

    public function franchiseList(): BelongsTo
    {
        return $this->belongsTo(FranchiseList::class);
    }

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(AnimeListStatus::class, 'status_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(AnimeListReview::class)->whereNull('hidden_at')->withInteractionCounts();
    }

    public function publicReviews(): HasMany
    {
        return $this->hasMany(AnimeListReview::class)->where('is_public', true)->whereNull('hidden_at')->withInteractionCounts();
    }

    public function scores(): HasMany
    {
        return $this->hasMany(AnimeListScore::class);
    }

    public function recordScoreHistory(float $score, ?float $previousScore = null): void
    {
        if ($previousScore !== null && round($previousScore, 1) === round($score, 1)) {
            return;
        }

        $this->scores()->create(['score' => round($score, 1)]);
    }

    public function resolveReviewVisibility(?bool $reviewIsPublic = null, bool $isFirstReview = false): bool
    {
        $parent = $this->franchiseList;

        if ($parent) {
            return $parent->resolveReviewVisibility($reviewIsPublic, $isFirstReview);
        }

        return $reviewIsPublic ?? true;
    }

    public function ownerId(): ?int
    {
        return $this->franchiseList?->user_id;
    }
}
