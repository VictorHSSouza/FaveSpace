<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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

    public function scopeWithoutAdultOnly(Builder $query): Builder
    {
        return $query->where(function (Builder $builder) {
            $builder->doesntHave('animes')
                ->orWhereHas('animes', fn (Builder $animes) => $animes->forActiveProvider()->withoutHentai());
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeSearch(Builder $query, array $filters): Builder
    {
        if (! empty($filters['q'])) {
            $q = $filters['q'];
            $query->where(function (Builder $builder) use ($q) {
                $builder->where('name', 'like', "%{$q}%")
                    ->orWhere('name_kanji', 'like', "%{$q}%")
                    ->orWhereHas('characterNicknames', function (Builder $nicknames) use ($q) {
                        $nicknames->where('nickname', 'like', "%{$q}%");
                    });
            });
        }

        if (! empty($filters['name'])) {
            $name = $filters['name'];
            $query->where(function (Builder $builder) use ($name) {
                $builder->where('name', 'like', "%{$name}%")
                    ->orWhere('name_kanji', 'like', "%{$name}%");
            });
        }

        foreach (['gender', 'age', 'blood_type'] as $exact) {
            if (! empty($filters[$exact])) {
                $query->where($exact, $filters[$exact]);
            }
        }

        if (isset($filters['favourites_min']) && $filters['favourites_min'] !== null && $filters['favourites_min'] !== '') {
            $query->where('favourites', '>=', (int) $filters['favourites_min']);
        }

        if (isset($filters['favourites_max']) && $filters['favourites_max'] !== null && $filters['favourites_max'] !== '') {
            $query->where('favourites', '<=', (int) $filters['favourites_max']);
        }

        if (! empty($filters['anime_id'])) {
            $animeId = (int) $filters['anime_id'];
            $role = $filters['role'] ?? null;
            $query->whereHas('animes', function (Builder $builder) use ($animeId, $role) {
                $builder->where('animes.id', $animeId);
                if (! empty($role)) {
                    $builder->where('anime_character.role', $role);
                }
            });
        } elseif (! empty($filters['role'])) {
            $role = $filters['role'];
            $query->whereHas('animes', function (Builder $builder) use ($role) {
                $builder->where('anime_character.role', $role);
            });
        }

        $sort = $filters['sort'] ?? 'name';
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['name', 'favourites', 'created_at'];
        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $order);
        }

        return $query;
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
