<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnimeSearchTest extends TestCase
{

    use RefreshDatabase, WithFaker;

    public function test_usuario_pode_pesquisar_animes(): void
    {

        $this->seed(RolesAndPermissionsSeeder::class);
    
        Anime::factory()->create([
            'title' => 'One Piece',
            'external_id' => 21,
            'mal_id' => 21,
            'source' => 'jikan',
        ]);

        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?q=One%20Piece');

        $response->assertStatus(200);
        $response->assertJsonPath('data.0.title', 'One Piece');
    }

    public function test_usuario_nao_pode_pesquisar_animes_sem_permissao(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $response = $this->getJson('/api/v1/anime/search?q=One%20Piece');

        $response->assertStatus(401);
    }

    public function test_usuario_nao_pode_pesquisar_animes_inexistente(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);  

        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?q=One%20Piece');

        $response->assertStatus(404);
        $response->assertJsonPath('message', 'No animes found.');
    }
}
