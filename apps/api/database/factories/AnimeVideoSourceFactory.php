<?php

namespace Database\Factories;

use App\Models\AnimeVideoSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeVideoSource>
 */
class AnimeVideoSourceFactory extends Factory
{
    protected $model = AnimeVideoSource::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'description' => fake()->sentence(),
        ];
    }
}
