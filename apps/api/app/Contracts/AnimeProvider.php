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
}
