<?php

namespace Database\Factories;

use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FranchiseList>
 */
class FranchiseListFactory extends Factory
{
    protected $model = FranchiseList::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'franchise_id' => Franchise::factory(),
            'status_id' => null,
            'progress' => null,
            'score' => null,
            'favorite' => false,
            'is_public' => false,
        ];
    }

    public function public(): static
    {
        return $this->state(fn () => ['is_public' => true]);
    }
}
