<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Character extends Model
{
    protected $fillable = [
        'mal_id',
        'name',
        'name_kanji',
        'about',
        'image',
        'url',
    ];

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
