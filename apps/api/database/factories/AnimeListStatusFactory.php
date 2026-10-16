<?php

namespace Database\Factories;

use App\Models\AnimeListStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeListStatus>
 */
class AnimeListStatusFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => fake()->randomElement(['Watching', 'Completed', 'On Hold', 'Dropped', 'Plan to Watch']),
        ];
    }
}
