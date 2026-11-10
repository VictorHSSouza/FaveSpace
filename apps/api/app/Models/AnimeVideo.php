<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnimeVideo extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'franchise_id',
        'anime_video_type_id',
        'anime_video_source_id',
        'title',
        'description',
        'url',
        'thumbnail_url',
        'is_public',
    ];

    protected $casts = [
        'franchise_id' => 'integer',
        'is_public' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where(fn ($owners) => $owners->whereNull('user_id')->orWhereHas('user', fn ($users) => $users->active()))
            ->whereHas('franchise', fn (Builder $franchises) => $franchises->forActiveProvider()->withoutHentai());
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(AnimeVideoType::class, 'anime_video_type_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(AnimeVideoSource::class, 'anime_video_source_id');
    }
}
