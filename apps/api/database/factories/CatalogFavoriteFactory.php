<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CatalogFavoriteFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'anime_id' => Anime::factory(), 'folder_id' => null];
    }
}
