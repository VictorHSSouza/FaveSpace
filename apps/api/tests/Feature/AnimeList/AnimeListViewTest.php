<?php

namespace Tests\Feature\AnimeList;

use App\Models\AnimeList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_usuario_pode_ver_sua_lista_de_animes(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        AnimeList::factory()->count(3)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/list');

        $response->assertStatus(200);
        $response->assertJsonCount(3, 'data');
    }

    public function test_usuario_nao_pode_ver_lista_de_animes_de_outro_usuario(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $user->assignRole('user');
        $otherUser->assignRole('user');

        AnimeList::factory()
            ->count(3)
            ->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/list');

        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');
    }

    public function test_usuario_nao_pode_ver_lista_de_animes_se_nao_estiver_autenticado(): void
    {
        $response = $this->getJson('/api/v1/anime/list');
        $response->assertStatus(401);
    }

    public function test_usuario_pode_ver_lista_publica_de_outro_usuario(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $viewer->assignRole('user');
        $owner->assignRole('user');

        AnimeList::factory()->create([
            'user_id' => $owner->id,
            'is_public' => true,
        ]);
        AnimeList::factory()->create([
            'user_id' => $owner->id,
            'is_public' => false,
        ]);

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/anime/users/{$owner->id}/list");

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.is_public', true);
    }
}
