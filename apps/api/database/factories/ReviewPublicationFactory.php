<?php

namespace Database\Factories;

use App\Models\FranchiseList;
use App\Models\ReviewPublication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReviewPublication>
 */
class ReviewPublicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'franchise_list_id' => fn () => FranchiseList::withoutEvents(fn () => FranchiseList::factory()->create())->id,
            'history_visibility' => 'private',
        ];
    }
}
