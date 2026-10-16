<?php

namespace Database\Factories;

use App\Models\AnimeList;
use App\Models\AnimeListReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeListReview>
 */
class AnimeListReviewFactory extends Factory
{
    protected $model = AnimeListReview::class;

    public function definition(): array
    {
        return [
            'anime_list_id' => AnimeList::factory(),
            'review' => fake()->paragraph(),
            'is_public' => false,
        ];
    }

    public function public(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_public' => true,
        ]);
    }

    public function private(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_public' => false,
        ]);
    }
}
