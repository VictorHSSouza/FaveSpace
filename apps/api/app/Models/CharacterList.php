<?php

namespace App\Models;

use App\Models\Concerns\HasReviewPublication;
use App\Models\Concerns\HasVisibility;
use App\Services\AudienceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CharacterList extends Model
{
    use HasReviewPublication, HasVisibility;

    protected $fillable = ['user_id', 'character_id', 'score', 'visibility', 'is_public'];

    protected function casts(): array
    {
        return ['score' => 'float', 'is_public' => 'boolean', 'tier_position' => 'integer', 'review_updated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(PersonalTier::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CharacterListReview::class)->whereNull('hidden_at');
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if (! $viewer->can('character.view')) {
            return $query->whereRaw('1=0');
        }
        $query->whereHas('user', fn ($users) => $users->audienceVisibleTo($viewer))
            ->whereHas('character', fn ($characters) => $characters->forActiveProvider()->withoutAdultOnly());

        return AudienceAccess::constrain($query, $viewer, 'character_lists.visibility', 'character_lists.user_id');
    }
}
