<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterList;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PrivacySettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_settings_report_profile_default_and_allowed_audiences(): void
    {
        $user = $this->user();

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/privacy')->assertOk()
            ->assertJsonPath('data.visibility', 'public')
            ->assertJsonPath('data.default_visibility', 'private')
            ->assertJsonPath('data.allowed_visibilities', ['public', 'friends', 'close_friends', 'private']);

        $this->patchJson('/api/v1/me/privacy', ['visibility' => 'private'])->assertOk()
            ->assertJsonPath('data.allowed_visibilities', ['followers', 'friends', 'close_friends', 'private']);
    }

    public function test_new_entries_use_the_default_audience_when_none_is_sent(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/privacy', ['default_visibility' => 'public'])
            ->assertOk()->assertJsonPath('data.default_visibility', 'public');

        $list = FranchiseList::factory()->make(['user_id' => $user->id]);
        $this->postJson('/api/v1/anime/lists', ['franchise_id' => $list->franchise_id])->assertCreated()
            ->assertJsonPath('data.visibility', 'public');
        $character = Character::factory()->create();
        $this->postJson('/api/v1/character/lists', ['character_id' => $character->id, 'score' => 8, 'expected_review_id' => null])
            ->assertSuccessful()->assertJsonPath('data.visibility', 'public');
        $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'visibility' => 'private', 'expected_review_id' => null])
            ->assertSuccessful()->assertJsonPath('data.visibility', 'private');
    }

    public function test_default_must_fit_the_profile_and_follows_profile_changes(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/privacy', ['default_visibility' => 'followers'])
            ->assertUnprocessable()->assertJsonValidationErrors('default_visibility');

        $this->patchJson('/api/v1/me/privacy', ['default_visibility' => 'public'])->assertOk();
        $this->patchJson('/api/v1/me/privacy', ['visibility' => 'private'])->assertOk()
            ->assertJsonPath('data.default_visibility', 'followers');
        $this->patchJson('/api/v1/me/privacy', ['visibility' => 'public', 'default_visibility' => 'friends'])->assertOk()
            ->assertJsonPath('data.visibility', 'public')->assertJsonPath('data.default_visibility', 'friends');
    }

    public function test_apply_to_existing_changes_only_my_lists_and_reviews(): void
    {
        $user = $this->user();
        $other = $this->user();
        $mine = FranchiseList::factory()->create(['user_id' => $user->id, 'visibility' => 'private']);
        $review = $mine->reviews()->create(['review' => 'Minha', 'visibility' => 'private']);
        $character = CharacterList::create(['user_id' => $user->id, 'character_id' => Character::factory()->create()->id, 'visibility' => 'close_friends']);
        $theirs = FranchiseList::factory()->create(['user_id' => $other->id, 'visibility' => 'private']);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/privacy', ['default_visibility' => 'public', 'apply_to_existing' => true])->assertOk();

        $this->assertSame('public', $mine->fresh()->visibility);
        $this->assertTrue($mine->fresh()->is_public);
        $this->assertSame('public', $review->fresh()->visibility);
        $this->assertSame('public', $character->fresh()->visibility);
        $this->assertSame('private', $theirs->fresh()->visibility);
        $this->actingAs($other, 'sanctum')->getJson("/api/v1/anime/lists/{$mine->id}")->assertOk();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }
}
