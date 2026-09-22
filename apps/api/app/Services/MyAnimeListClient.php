<?php

namespace App\Services;

use App\DTOs\AnimeData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;

class MyAnimeListClient implements AnimeProvider, CharacterProvider
{
    public string $name = 'myanimelist';
    public function search(string $query): ?AnimeData { return null; }
    public function getAnimePage( int $page = 1, int $limit = 10 ): array { return []; }
    public function getCharacters(int $malId): array { return []; }
}
