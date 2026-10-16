<?php

namespace Tests\Feature\Follow;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_usuario_pode_seguir_outro_usuario(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/users/{$target->id}/follow");

        $response->assertStatus(200);
        $this->assertTrue($user->fresh()->following->contains($target));
    }

    public function test_usuario_pode_deixar_de_seguir(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        $user->following()->attach($target->id);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/users/{$target->id}/follow");

        $response->assertStatus(200);
        $this->assertFalse($user->fresh()->following->contains($target));
    }

    public function test_usuario_nao_pode_seguir_a_si_mesmo(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/users/{$user->id}/follow");

        $response->assertStatus(422);
    }

    public function test_usuario_pode_listar_followers(): void
    {
        $user = User::factory()->create();
        $follower = User::factory()->create(['username' => 'follower1']);
        $follower->following()->attach($user->id);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/users/{$user->id}/followers");

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.username', 'follower1');
    }

    public function test_follow_exige_autenticacao(): void
    {
        $user = User::factory()->create();

        $this->postJson("/api/v1/users/{$user->id}/follow")->assertStatus(401);
    }
}
