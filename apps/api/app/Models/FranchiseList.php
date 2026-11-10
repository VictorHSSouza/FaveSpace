<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogFavorites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FranchiseList extends Model
{
    use HasCatalogFavorites;
    use HasFactory;

    protected $fillable = [
        'user_id',
        'franchise_id',
        'status_id',
        'progress',
        'score',
        'favorite',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'favorite' => 'boolean',
            'is_public' => 'boolean',
            'score' => 'float',
            'progress' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereHas('user', fn ($users) => $users->active())
            ->whereHas('franchise', fn (Builder $franchises) => $franchises->forActiveProvider()->withoutHentai());
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(AnimeListStatus::class, 'status_id');
    }

    public function seasons(): HasMany
    {
        return $this->hasMany(AnimeList::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(FranchiseListReview::class)->whereNull('hidden_at');
    }

    public function publicReviews(): HasMany
    {
        return $this->hasMany(FranchiseListReview::class)->where('is_public', true)->whereNull('hidden_at');
    }

    public function latestPublicReview(): HasOne
    {
        return $this->hasOne(FranchiseListReview::class)->ofMany(['created_at' => 'max', 'id' => 'max'], fn ($query) => $query->where('is_public', true)->whereNull('hidden_at'));
    }

    public function scores(): HasMany
    {
        return $this->hasMany(FranchiseListScore::class);
    }

    public function recordScoreHistory(?float $score, ?float $previousScore = null): void
    {
        if ($score === null) {
            return;
        }

        if ($previousScore !== null && round($previousScore, 1) === round($score, 1)) {
            return;
        }

        $this->scores()->create(['score' => round($score, 1)]);
    }

    public function resolveReviewVisibility(?bool $reviewIsPublic = null, bool $isFirstReview = false): bool
    {
        if (! $this->is_public) {
            return false;
        }

        if ($isFirstReview) {
            return true;
        }

        return $reviewIsPublic ?? true;
    }

    public function syncReviewsVisibilityFromList(): void
    {
        if (! $this->is_public) {
            $this->reviews()->update(['is_public' => false]);
            foreach ($this->seasons as $season) {
                $season->reviews()->update(['is_public' => false]);
            }
        }
    }

    public function isCompleted(): bool
    {
        return $this->status?->status === 'Completed';
    }

    public function effectiveScore(): ?float
    {
        if ($this->score !== null) {
            return (float) $this->score;
        }

        if (array_key_exists('seasons_avg_score', $this->getAttributes())) {
            return $this->seasons_avg_score !== null ? round((float) $this->seasons_avg_score, 1) : null;
        }

        $seasonScores = $this->relationLoaded('seasons')
            ? $this->seasons->pluck('score')->filter(fn ($s) => $s !== null)
            : $this->seasons()->whereNotNull('score')->pluck('score');

        if ($seasonScores->isEmpty()) {
            return null;
        }

        return round((float) $seasonScores->avg(), 1);
    }

    public function scoreManual(): bool
    {
        return $this->score !== null;
    }
}
