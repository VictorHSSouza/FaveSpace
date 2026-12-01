<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('user');

        return $user;
    }

    public function test_finds_people_by_name_or_username_with_their_follow_state(): void
    {
        $viewer = $this->user(['name' => 'Marina Viewer', 'username' => 'viewer']);
        $public = $this->user(['name' => 'Marina Okada', 'username' => 'marina']);
        $private = $this->user(['name' => 'Lucas Tanaka', 'username' => 'lucas_mar', 'visibility' => 'private', 'bio' => 'Hidden']);
        $this->user(['name' => 'Rafael Lima', 'username' => 'rafa']);
        $this->user(['name' => 'Mariana Suspensa', 'username' => 'suspended', 'suspended_at' => now()]);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/users/{$public->id}/follow")->assertOk();

        $this->getJson('/api/v1/users/search?q=MAR')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $private->id)
            ->assertJsonPath('data.0.can_view_content', false)
            ->assertJsonMissingPath('data.0.bio')
            ->assertJsonPath('data.1.id', $public->id)
            ->assertJsonPath('data.1.viewer_follows', true);
        $this->getJson('/api/v1/users/search?q=@rafa')->assertOk()->assertJsonPath('data.0.username', 'rafa');
        $this->getJson('/api/v1/users/search?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/users/search')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_hides_people_who_blocked_the_viewer(): void
    {
        $viewer = $this->user();
        $blocker = $this->user(['name' => 'Bloqueio Total']);
        $this->actingAs($blocker, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/block")->assertOk();

        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/users/search?q=bloqueio')->assertOk()->assertJsonCount(0, 'data');
    }
}
