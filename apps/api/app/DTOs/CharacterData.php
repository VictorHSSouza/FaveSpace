<?php

namespace App\DTOs;

class CharacterData
{
    public function __construct(
        public readonly int $externalId,
        public readonly ?int $malId,
        public readonly string $name,
        public readonly ?string $nameKanji,
        public readonly array $images,
        public readonly ?string $about,
        public readonly array $nicknames,
        public readonly ?string $role,
        /** @var VoiceActorData[] */
        public readonly array $voiceActors,
        public readonly string $source,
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
        ];
    }
}
