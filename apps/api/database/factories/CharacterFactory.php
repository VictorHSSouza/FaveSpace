<?php

namespace Database\Factories;

use App\Models\Character;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Character>
 */
class CharacterFactory extends Factory
{
    public function definition(): array
    {
        $externalId = fake()->unique()->numberBetween(1, 100000);

        return [
            'name' => fake()->name(),
            'external_id' => $externalId,
            'mal_id' => $externalId,
            'source' => config('services.anime.provider', 'jikan'),
        ];
    }
}
