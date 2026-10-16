<?php

namespace App\DTOs;

class AnimeData
{
    public function __construct(
        public readonly int $externalId,
        public readonly ?int $malId,
        public readonly string $title,
        public readonly ?string $titleEnglish,
        public readonly ?string $titleJapanese,
        public readonly ?string $type,
        public readonly ?int $episodes,
        public readonly ?string $status,
        public readonly ?float $score,
        public readonly ?string $synopsis,
        public readonly ?string $image,
        public readonly string $source,
        public readonly ?array $genres = null
    ) {}

    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'mal_id' => $this->malId,
            'title' => $this->title,
            'title_english' => $this->titleEnglish,
            'title_japanese' => $this->titleJapanese,
            'type' => $this->type,
            'episodes' => $this->episodes,
            'status' => $this->status,
            'score' => $this->score,
            'synopsis' => $this->synopsis,
            'image' => $this->image,
            'source' => $this->source,
            'genres' => $this->genres,
        ];
    }
}
