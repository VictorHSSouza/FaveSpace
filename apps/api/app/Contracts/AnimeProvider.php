<?php

namespace App\Contracts;

use App\DTOs\AnimeData;

interface AnimeProvider
{
    public function search(string $query): ?AnimeData;

    /**
     * @return AnimeData[]
     */
    public function getAnimePage(
        int $page = 1,
        int $limit = 10
    ): array;
}
