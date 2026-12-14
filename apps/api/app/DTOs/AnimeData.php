<?php

namespace App\DTOs;

class AnimeData
{
    /**
     * @param  array<int, array{id:int,mal_id:?int,name:string}>|null  $genres
     * @param  array<int, array{type:string,url:string}>|null  $images
     * @param  array<int, array{id:int,name:string,is_animation_studio:bool,url:?string,is_main:bool}>|null  $studios
     * @param  array<int, array{id:int,name:string,description:?string,category:?string,is_general_spoiler:bool,is_adult:bool,rank:?int,is_media_spoiler:bool}>|null  $tags
     * @param  array<int, array{id:int,mal_id:?int,name:string,role:?string,image:?string}>|null  $staff
     */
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
        public readonly string $source,
        public readonly ?int $popularity = null,
        public readonly ?string $season = null,
        public readonly ?int $seasonYear = null,
        public readonly ?string $startDate = null,
        public readonly ?string $endDate = null,
        public readonly bool $isAdult = false,
        public readonly ?array $genres = null,
        public readonly ?array $images = null,
        public readonly ?array $studios = null,
        public readonly ?array $tags = null,
        public readonly ?array $staff = null,
        /** Quanto de startDate o provedor conhece: day, month ou year (o resto é preenchido com 01). */
        public readonly ?string $startDatePrecision = null,
        /** Sinopse em português dada pela própria fonte (o TMDB tem traduções). */
        public readonly ?string $synopsisPtBr = null,
    ) {}

    /** Inverso de {@see toArray()}, para os dados guardados na área de preparo da troca. */
    public static function fromArray(array $data): self
    {
        return new self(
            externalId: (int) $data['external_id'], malId: $data['mal_id'] ?? null, title: (string) $data['title'],
            titleEnglish: $data['title_english'] ?? null, titleJapanese: $data['title_japanese'] ?? null, type: $data['type'] ?? null,
            episodes: $data['episodes'] ?? null, status: $data['status'] ?? null, score: isset($data['score']) ? (float) $data['score'] : null,
            synopsis: $data['synopsis'] ?? null, source: (string) $data['source'], popularity: $data['popularity'] ?? null,
            season: $data['season'] ?? null, seasonYear: $data['season_year'] ?? null, startDate: $data['start_date'] ?? null,
            endDate: $data['end_date'] ?? null, isAdult: (bool) ($data['is_adult'] ?? false), genres: $data['genres'] ?? null,
            images: $data['images'] ?? null, studios: $data['studios'] ?? null, tags: $data['tags'] ?? null, staff: $data['staff'] ?? null,
            startDatePrecision: $data['start_date_precision'] ?? null, synopsisPtBr: $data['synopsis_pt_br'] ?? null,
        );
    }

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
            'popularity' => $this->popularity,
            'synopsis' => $this->synopsis,
            'synopsis_pt_br' => $this->synopsisPtBr,
            'season' => $this->season,
            'season_year' => $this->seasonYear,
            'start_date' => $this->startDate,
            'start_date_precision' => $this->startDatePrecision,
            'end_date' => $this->endDate,
            'is_adult' => $this->isAdult,
            'source' => $this->source,
            'genres' => $this->genres,
            'images' => $this->images,
            'studios' => $this->studios,
            'tags' => $this->tags,
            'staff' => $this->staff,
        ];
    }
}
