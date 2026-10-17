<?php

namespace App\Contracts;

use App\DTOs\CharacterData;

interface CharacterProvider
{
    public string $name { get; }

    /**
     * Fetch one page of characters for an anime.
     *
     * @return array{characters: CharacterData[], has_next_page: bool}
     */
    public function getCharactersPage(int $externalId, int $page = 1): array;
}
