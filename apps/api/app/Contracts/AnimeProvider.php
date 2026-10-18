<?php

namespace App\Contracts;

use App\DTOs\AnimeData;

interface AnimeProvider
{
    public string $name { get; }

    public function search(string $query): ?AnimeData;

    /**
     * @return AnimeData[]
     */
    public function getAnimePage(
        int $page = 1,
        int $limit = 10,
        ?int $year = null,
        ?string $status = null,
    ): array;

    public function getAnimeById(int $externalId): ?AnimeData;

    /**
     * @return list<array{relation_type: string, external_id: int}>
     */
    public function getAnimeRelations(int $externalId): array;
}
