<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\Franchise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Franchise>
 */
class FranchiseFactory extends Factory
{
    protected $model = Franchise::class;

    public function definition(): array
    {
        return [
            'source' => config('services.anime.provider', 'jikan'),
            'title' => fake()->words(3, true),
            'title_english' => null,
            'representative_anime_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Franchise $franchise) {
            if ($franchise->representative_anime_id) {
                return;
            }

            $anime = Anime::factory()->create([
                'source' => $franchise->source,
                'franchise_id' => $franchise->id,
                'title' => $franchise->title ?? fake()->words(3, true),
            ]);

            $franchise->update([
                'representative_anime_id' => $anime->id,
                'title' => $anime->title,
                'title_english' => $anime->title_english,
            ]);
        });
    }
}
