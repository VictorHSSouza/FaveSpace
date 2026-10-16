<?php

namespace App\Contracts;

interface CharacterProvider
{
    public string $name { get; }

    /**
     * @param  int  $externalId  Provider-native anime ID
     */
    public function getCharacters(int $externalId): array;
}
