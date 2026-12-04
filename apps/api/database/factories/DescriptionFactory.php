<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\Description;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Description>
 */
class DescriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'describable_type' => 'anime',
            'describable_id' => Anime::factory(),
            'language' => Description::PROVIDER_LANGUAGE,
            'text' => fake()->paragraph(),
            'origin' => 'provider',
            'provider' => config('services.anime.provider', 'jikan'),
            'status' => 'approved',
        ];
    }

    /** Texto escrito por um membro, ainda sem revisão. */
    public function community(string $language = 'pt-BR'): static
    {
        return $this->state(fn () => [
            'language' => $language,
            'origin' => 'community',
            'provider' => null,
            'status' => 'pending',
        ]);
    }
}
