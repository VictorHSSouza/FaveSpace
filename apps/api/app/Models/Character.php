<?php

namespace App\Models;

use App\Models\Concerns\HasDescriptions;
use App\Services\CatalogSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Character extends Model
{
    use HasDescriptions;
    use HasFactory;

    /** As descrições publicadas, para a API escolher o idioma (HasDescriptions::describeIn). */
    protected $with = ['approvedDescriptions'];

    protected $fillable = [
        'external_id',
        'mal_id',
        'source',
        'name',
        'name_kanji',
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

    /** Texto do provedor, guardado em `descriptions`; a coluna `about` saiu da tabela. */
    protected function about(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->providerDescriptionText());
    }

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

    /**
     * Adds the franchise the character comes from as origin_franchise_id, origin_title and
     * origin_title_english: the one where they are a main character, else the earliest one.
     */
    public function scopeWithOrigin(Builder $query): Builder
    {
        $origin = fn (string $column): Builder => Franchise::query()
            ->select("franchises.{$column}")
            ->join('animes', 'animes.franchise_id', '=', 'franchises.id')
            ->join('anime_character', 'anime_character.anime_id', '=', 'animes.id')
            ->whereColumn('anime_character.character_id', 'characters.id')
            ->where(fn (Builder $animes) => $animes->whereNull('animes.is_adult')->orWhere('animes.is_adult', false))
            ->orderByRaw("CASE WHEN anime_character.role = 'MAIN' THEN 0 ELSE 1 END")
            ->orderByRaw('animes.start_date IS NULL')
            ->orderBy('animes.start_date')
            ->orderBy('animes.id')
            ->limit(1);

        return $query->addSelect([
            'origin_franchise_id' => $origin('id'),
            'origin_title' => $origin('title'),
            'origin_title_english' => $origin('title_english'),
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
