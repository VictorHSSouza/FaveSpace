<?php

namespace App\DTOs;

class VoiceActorData
{
    public function __construct(
        public readonly int $malId,
        public readonly string $name,
        public readonly ?string $language,
        public readonly ?array $images = null,
    ) {}

    public function toArray(): array
    {
        return [
            'mal_id' => $this->malId,
            'name' => $this->name,
            'language' => $this->language,
            'images' => $this->images,
        ];
    }
}
