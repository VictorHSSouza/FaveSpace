<?php

namespace App\DTOs;

class VoiceActorData
{
    public function __construct(
        public readonly int $externalId,
        public readonly ?int $malId,
        public readonly string $name,
        public readonly ?string $language,
        public readonly string $source,
        public readonly ?array $images = null,
    ) {}

    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'mal_id' => $this->malId,
            'name' => $this->name,
            'language' => $this->language,
            'source' => $this->source,
            'images' => $this->images,
        ];
    }
}
