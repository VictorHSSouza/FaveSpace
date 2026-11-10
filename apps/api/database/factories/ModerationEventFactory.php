<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ModerationEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'actor_id' => User::factory(),
            'actor_original_id' => fn (array $attributes) => $attributes['actor_id'],
            'action' => 'user_suspended', 'target_type' => 'user', 'target_id' => 1,
            'reason' => 'Moderation decision', 'before_state' => ['suspended' => false], 'after_state' => ['suspended' => true],
        ];
    }
}
