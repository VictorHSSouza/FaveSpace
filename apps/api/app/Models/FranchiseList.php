<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogFavorites;
use App\Models\Concerns\HasReviewPublication;
use App\Models\Concerns\HasVisibility;
use App\Models\Concerns\TracksWatchDates;
use App\Services\AudienceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FranchiseList extends Model
{
    use HasCatalogFavorites;
    use HasFactory;
    use HasReviewPublication;
    use HasVisibility;
    use TracksWatchDates;

    protected $fillable = [
        'user_id',
        'franchise_id',
        'status_id',
        'progress',
        'score',
        'favorite',
        'is_public', 'visibility',
    ];

    protected function casts(): array
    {
        return [
            'favorite' => 'boolean',
            'is_public' => 'boolean',
            'score' => 'float',
            'progress' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected function tracksStartDate(): bool
    {
        return true;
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

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if (! $viewer->can('anime.view')) {
            return $query->whereRaw('1 = 0');
        }
        $query->available()->whereHas('user', fn ($users) => $users->audienceVisibleTo($viewer));

        return AudienceAccess::constrain($query, $viewer, 'franchise_lists.visibility', 'franchise_lists.user_id');
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(PersonalTier::class);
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
