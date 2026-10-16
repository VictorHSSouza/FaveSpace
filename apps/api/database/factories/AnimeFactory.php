<?php

namespace Database\Factories;

use App\Models\Anime;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Anime>
 */
class AnimeFactory extends Factory
{
    public function definition(): array
    {
        $externalId = fake()->unique()->numberBetween(1, 100000);

        return [
            'title' => fake()->words(3, true),
            'external_id' => $externalId,
            'mal_id' => $externalId,
            'source' => config('services.anime.provider', 'jikan'),
        ];
    }
}
