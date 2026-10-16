<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnimeList extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'user_id',
        'anime_id',
        'progress',
        'score',
        'favorite',
        'is_public',
        'status_id',
    ];

    protected function casts(): array
    {
        return [
            'favorite' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function anime()
    {
        return $this->belongsTo(Anime::class);
    }

    public function status()
    {
        return $this->belongsTo(AnimeListStatus::class, 'status_id');
    }

    public function reviews()
    {
        return $this->hasMany(AnimeListReview::class);
    }

    public function publicReviews()
    {
        return $this->hasMany(AnimeListReview::class)->where('is_public', true);
    }

    public function scores()
    {
        return $this->hasMany(AnimeListScore::class);
    }

    /**
     * Append a score history entry when the value changes (or on first score).
     */
    public function recordScoreHistory(int $score, ?int $previousScore = null): void
    {
        if ($previousScore !== null && $previousScore === $score) {
            return;
        }

        $this->scores()->create(['score' => $score]);
    }

    /**
     * Lista privada força review privada.
     * Primeira review herda a visibilidade da lista.
     * Reviews seguintes em lista pública podem ser privadas via $reviewIsPublic.
     */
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
        }
    }

    /**
     * @param  array<int, array{id: int, is_public: bool}>  $reviews
     */
    public function syncExistingReviewsVisibility(array $reviews): void
    {
        foreach ($reviews as $reviewData) {
            $review = $this->reviews()->whereKey($reviewData['id'])->first();

            if (! $review) {
                continue;
            }

            $review->update([
                'is_public' => $this->resolveReviewVisibility(
                    (bool) $reviewData['is_public'],
                    isFirstReview: false,
                ),
            ]);
        }
    }
}
