<?php

namespace Database\Factories;

use App\Models\CloseFriendMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<CloseFriendMembership>
 */
class CloseFriendMembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'member_id' => User::factory(),
            'follow_id' => function (array $attributes) {
                DB::table('follows')->insertOrIgnore(['follower_id' => $attributes['member_id'], 'following_id' => $attributes['owner_id'], 'created_at' => now(), 'updated_at' => now()]);

                return DB::table('follows')->where('follower_id', $attributes['member_id'])->where('following_id', $attributes['owner_id'])->value('id');
            },
            'accepted_at' => now(),
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['accepted_at' => now()]);
    }
}
