<?php

namespace Database\Factories;

use App\Models\AnimeVideoType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeVideoType>
 */
class AnimeVideoTypeFactory extends Factory
{
    protected $model = AnimeVideoType::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'description' => fake()->sentence(),
        ];
    }
}
