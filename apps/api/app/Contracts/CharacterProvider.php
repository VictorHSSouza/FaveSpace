<?php

namespace App\Contracts;

interface CharacterProvider
{
    public string $name { get; }

    public function getCharacters(int $malId): array;
}
