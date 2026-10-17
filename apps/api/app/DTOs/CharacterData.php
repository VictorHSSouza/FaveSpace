<?php

namespace App\DTOs;

class CharacterData
{
    /**
     * @param  array<int, array{type?:string,url:string}>  $images
     * @param  list<string>  $nicknames
     * @param  VoiceActorData[]  $voiceActors
     */
    public function __construct(
        public readonly int $externalId,
        public readonly ?int $malId,
        public readonly string $name,
        public readonly ?string $nameKanji,
        public readonly array $images,
        public readonly ?string $about,
        public readonly array $nicknames,
        public readonly ?string $role,
        public readonly array $voiceActors,
        public readonly string $source,
        public readonly ?string $birthDate = null,
        public readonly ?string $gender = null,
        public readonly ?string $age = null,
        public readonly ?string $bloodType = null,
        public readonly ?int $favourites = null,
        public readonly ?string $url = null,
    ) {}

    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'mal_id' => $this->malId,
            'name' => $this->name,
            'name_kanji' => $this->nameKanji,
            'images' => $this->images,
            'about' => $this->about,
            'nicknames' => $this->nicknames,
            'role' => $this->role,
            'voice_actors' => array_map(
                fn (VoiceActorData $voiceActor) => $voiceActor->toArray(),
                $this->voiceActors
            ),
            'source' => $this->source,
            'birth_date' => $this->birthDate,
            'gender' => $this->gender,
            'age' => $this->age,
            'blood_type' => $this->bloodType,
            'favourites' => $this->favourites,
            'url' => $this->url,
        ];
    }
}
