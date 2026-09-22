<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoiceActor extends Model
{
    protected $fillable = [
        'mal_id',
        'name',
        'language',
        'url',
    ];

    public function characters()
    {
        return $this->belongsToMany(Character::class, 'character_voice_actors', 'voice_actor_id', 'character_id')->withTimestamps()->withPivot('language');
    }

    public function voiceActorImages()
    {
        return $this->hasMany(VoiceActorImage::class);
    }

}
