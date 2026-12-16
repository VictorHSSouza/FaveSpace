<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class UserBlockTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_blocked_people_are_listed_with_their_public_card(): void
    {
        [$ana, $bia, $caio] = User::factory()->count(3)->create();
        $this->actingAs($ana, 'sanctum');
        $this->postJson("/api/v1/users/{$bia->id}/block")->assertOk();
        $this->postJson("/api/v1/users/{$caio->id}/block")->assertOk();

        $this->getJson('/api/v1/blocks')->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.blocked_id', $caio->id)
            ->assertJsonPath('data.1.blocked', ['id' => $bia->id, 'name' => $bia->name, 'username' => $bia->username, 'avatar' => $bia->avatar]);

        $this->deleteJson("/api/v1/users/{$bia->id}/block")->assertOk();
        $this->getJson('/api/v1/blocks')->assertJsonPath('total', 1);
        $this->actingAs($bia, 'sanctum')->getJson('/api/v1/blocks')->assertJsonPath('total', 0);
    }

    public function test_only_the_blocker_still_opens_the_basic_profile_card(): void
    {
        [$ana, $bia] = User::factory()->count(2)->create();
        $this->actingAs($ana, 'sanctum');
        $this->getJson("/api/v1/profile/{$bia->id}")->assertOk()->assertJsonPath('data.viewer_blocked', false);
        $this->postJson("/api/v1/users/{$bia->id}/follow")->assertOk();

        $this->postJson("/api/v1/users/{$bia->id}/block")->assertOk();
        $this->getJson("/api/v1/profile/{$bia->id}")->assertOk()
            ->assertJsonPath('data.viewer_blocked', true)
            ->assertJsonPath('data.viewer_follows', false)
            ->assertJsonPath('data.can_view_content', false);

        $this->getJson("/api/v1/profile/{$bia->id}")->assertJsonMissingPath('data.bio')->assertJsonMissingPath('data.followers_count');
        $this->getJson("/api/v1/users/{$bia->id}/followers")->assertNotFound();
        $this->getJson("/api/v1/users/{$bia->id}/achievements")->assertNotFound();

        // Quem foi bloqueado não fica sabendo: o perfil some para ele.
        $this->actingAs($bia, 'sanctum')->getJson("/api/v1/profile/{$ana->id}")->assertNotFound();

        $this->actingAs($ana, 'sanctum')->deleteJson("/api/v1/users/{$bia->id}/block")->assertOk();
        $this->getJson("/api/v1/profile/{$bia->id}")->assertJsonPath('data.viewer_blocked', false)->assertJsonPath('data.can_view_content', true);
    }
}
