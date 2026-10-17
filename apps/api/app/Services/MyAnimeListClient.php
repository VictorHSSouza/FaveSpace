<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\DTOs\AnimeData;

class MyAnimeListClient implements AnimeProvider, CharacterProvider
{
    public string $name = 'mal';

    public function search(string $query): ?AnimeData
    {
        return null;
    }

    public function getAnimePage(
        int $page = 1,
        int $limit = 10,
        ?int $year = null,
        ?string $status = null,
    ): array {
        return [];
    }

    public function getCharacters(int $externalId): array
    {
        return [];
    }
}
