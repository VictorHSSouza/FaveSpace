<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoiceActorImage extends Model
{
    protected $fillable = [
        'voice_actor_id',
        'image_url',
    ];

    public function voiceActor()
    {
        return $this->belongsTo(VoiceActor::class, 'voice_actor_id');
    }
}
