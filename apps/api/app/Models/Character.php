<?php

namespace App\Models;

use App\Services\CatalogSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Character extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id',
        'mal_id',
        'source',
        'name',
        'name_kanji',
        'about',
        'birth_date',
        'gender',
        'age',
        'blood_type',
        'favourites',
        'url',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'mal_id' => 'integer',
        'birth_date' => 'date',
        'favourites' => 'integer',
    ];

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    public function scopeWithImage(Builder $query): Builder
    {
        return $query->addSelect([
            'image' => CharacterImage::select('image_url')
                ->whereColumn('character_images.character_id', 'characters.id')
                ->whereRaw("TRIM(image_url) <> ''")
                ->orderBy('id')
                ->limit(1),
        ]);
    }

    public function scopeWithoutAdultOnly(Builder $query): Builder
    {
        return $query->where(function (Builder $builder) {
            $builder->doesntHave('animes')
                ->orWhereHas('animes', fn (Builder $animes) => $animes->forActiveProvider()->withoutHentai());
        });
    }

    public function scopeSearch(Builder $query, array $filters): Builder
    {
        return CatalogSearch::character($filters, $query);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(CharacterQuote::class);
    }

    public function animes()
    {
        return $this->belongsToMany(Anime::class, 'anime_character', 'character_id', 'anime_id')->withTimestamps()->withPivot('role');
    }

    public function characterNicknames()
    {
        return $this->hasMany(CharacterNickname::class);
    }

    public function characterImages()
    {
        return $this->hasMany(CharacterImage::class);
    }

    public function voiceActors()
    {
        return $this->belongsToMany(VoiceActor::class, 'character_voice_actors', 'character_id', 'voice_actor_id')->withTimestamps()->withPivot('language');
    }
}
