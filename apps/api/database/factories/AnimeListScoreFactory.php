<?php

namespace Database\Factories;

use App\Models\AnimeList;
use App\Models\AnimeListScore;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeListScore>
 */
class AnimeListScoreFactory extends Factory
{
    protected $model = AnimeListScore::class;

    public function definition(): array
    {
        return [
            'anime_list_id' => AnimeList::factory(),
            'score' => fake()->numberBetween(0, 10),
        ];
    }
}
