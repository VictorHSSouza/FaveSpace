<?php

namespace Tests\Feature;

use App\Models\Franchise;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_new_account_confirms_the_email_before_picking_animes_and_finishes(): void
    {
        $user = $this->user(['email_verified_at' => null, 'onboarded_at' => null, 'default_visibility' => 'private']);
        [$first, $second] = $this->franchises(2);
        $friend = $this->user();

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/user')->assertJsonPath('onboarded_at', null);
        $this->getJson('/api/v1/me/onboarding/picks')->assertForbidden()->assertJsonPath('code', 'EMAIL_UNVERIFIED');
        $this->postJson('/api/v1/me/onboarding', ['complete' => true])->assertForbidden();

        $user->markEmailAsVerified();
        $this->getJson('/api/v1/me/onboarding/picks')->assertOk()->assertJsonCount(2, 'data');

        $this->postJson('/api/v1/me/onboarding', ['items' => [
            ['franchise_id' => $first->id, 'score' => 9],
            ['franchise_id' => $second->id],
        ], 'follow_ids' => [$friend->id], 'complete' => true])->assertOk()->assertJsonPath('data.added', 2);

        $this->assertDatabaseHas('franchise_lists', ['user_id' => $user->id, 'franchise_id' => $first->id, 'score' => 9, 'visibility' => 'private']);
        $this->assertDatabaseHas('follows', ['follower_id' => $user->id, 'following_id' => $friend->id]);
        $this->assertNotNull($user->fresh()->onboarded_at);
        $this->getJson('/api/v1/me/onboarding/picks')->assertJsonCount(0, 'data');
    }

    public function test_items_are_limited_and_must_be_listed_catalog_entries(): void
    {
        $user = $this->user(['onboarded_at' => null]);
        $hidden = Franchise::factory()->create(['source' => config('services.anime.provider')]);
        $hidden->animes()->update(['is_adult' => true]);
        Franchise::refreshListed();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/onboarding', ['items' => [['franchise_id' => $hidden->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.franchise_id');
        $this->postJson('/api/v1/me/onboarding', ['items' => array_fill(0, 21, ['franchise_id' => $hidden->id])])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('franchise_lists', 0);
    }

    public function test_skipping_marks_the_account_and_existing_accounts_are_already_done(): void
    {
        $user = $this->user(['onboarded_at' => null]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/onboarding', ['complete' => true])->assertOk();

        $this->assertNotNull($user->fresh()->onboarded_at);
    }

    public function test_the_chosen_audience_applies_to_the_animes_of_the_same_request(): void
    {
        $user = $this->user(['onboarded_at' => null]);
        $friend = $this->user();
        $friend->following()->attach($user->id);
        [$first] = $this->franchises(1);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/onboarding', [
            'items' => [['franchise_id' => $first->id, 'score' => 9]], 'default_visibility' => 'public', 'complete' => true,
        ])->assertOk()->assertJsonPath('data.default_visibility', 'public');

        $this->getJson('/api/v1/user')->assertJsonPath('default_visibility', 'public');
        $this->assertDatabaseHas('franchise_lists', ['user_id' => $user->id, 'visibility' => 'public']);
        $this->actingAs($friend, 'sanctum')->getJson('/api/v1/feed')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_skipping_does_not_choose_an_audience_and_keeps_new_items_private(): void
    {
        $user = $this->user(['onboarded_at' => null]);
        [$first, $second] = $this->franchises(2);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/onboarding', ['complete' => true])
            ->assertOk()->assertJsonPath('data.default_visibility', null);
        $this->postJson('/api/v1/me/onboarding', ['items' => [['franchise_id' => $first->id]]])->assertOk();

        $this->assertDatabaseHas('franchise_lists', ['user_id' => $user->id, 'visibility' => 'private']);
        $this->assertNull($user->fresh()->default_visibility);
    }

    public function test_a_private_profile_cannot_choose_everyone_and_nothing_is_saved(): void
    {
        $user = $this->user(['onboarded_at' => null, 'visibility' => 'private']);
        [$first] = $this->franchises(1);
        $body = ['items' => [['franchise_id' => $first->id]], 'complete' => true];

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/onboarding', [...$body, 'default_visibility' => 'public'])
            ->assertUnprocessable()->assertJsonValidationErrors('default_visibility');
        $this->assertDatabaseCount('franchise_lists', 0);
        $this->assertNull($user->fresh()->onboarded_at);

        $this->postJson('/api/v1/me/onboarding', [...$body, 'default_visibility' => 'followers'])->assertOk();
        $this->assertDatabaseHas('franchise_lists', ['user_id' => $user->id, 'visibility' => 'followers']);
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('user');

        return $user;
    }

    /** @return list<Franchise> */
    private function franchises(int $count): array
    {
        $franchises = Franchise::factory()->count($count)->create(['source' => config('services.anime.provider')])->all();
        Franchise::refreshListed();

        return $franchises;
    }
}
