<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeList>
 */
class AnimeListFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'anime_id' => Anime::factory(),
            'progress' => fake()->numberBetween(0, 100),
            'score' => fake()->numberBetween(0, 10),
            'favorite' => fake()->boolean(),
            'is_public' => false,
            'status_id' => AnimeListStatus::factory(),
        ];
    }
}
