<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_usuario_pode_ver_proprio_perfil(): void
    {
        $user = User::factory()->create([
            'username' => 'animefan',
            'bio' => 'I love anime',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/profile/me');

        $response->assertStatus(200);
        $response->assertJsonPath('data.username', 'animefan');
        $response->assertJsonPath('data.bio', 'I love anime');
    }

    public function test_usuario_pode_ver_perfil_publico(): void
    {
        $viewer = User::factory()->create();
        $profile = User::factory()->create(['username' => 'publicuser']);

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/profile/{$profile->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.username', 'publicuser');
    }

    public function test_usuario_pode_atualizar_proprio_perfil(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->putJson('/api/v1/profile/me', [
            'username' => 'newname',
            'bio' => 'Updated bio',
            'avatar' => 'https://example.com/avatar.png',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.username', 'newname');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'username' => 'newname',
            'bio' => 'Updated bio',
        ]);
    }

    public function test_perfil_exige_autenticacao(): void
    {
        $user = User::factory()->create();

        $this->getJson("/api/v1/profile/{$user->id}")->assertStatus(401);
        $this->putJson('/api/v1/profile/me', ['bio' => 'x'])->assertStatus(401);
    }
}
