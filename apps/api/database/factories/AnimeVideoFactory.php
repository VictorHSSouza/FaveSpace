<?php

namespace Database\Factories;

use App\Models\AnimeVideo;
use App\Models\AnimeVideoSource;
use App\Models\AnimeVideoType;
use App\Models\Franchise;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeVideo>
 */
class AnimeVideoFactory extends Factory
{
    protected $model = AnimeVideo::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'franchise_id' => Franchise::factory(),
            'anime_video_type_id' => AnimeVideoType::factory(),
            'anime_video_source_id' => AnimeVideoSource::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->paragraph(),
            'url' => 'https://www.youtube.com/watch?v='.fake()->regexify('[A-Za-z0-9_-]{11}'),
            'thumbnail_url' => fake()->optional()->imageUrl(),
            'is_public' => false,
        ];
    }

    public function public(): static
    {
        return $this->state(fn () => ['is_public' => true]);
    }
}
