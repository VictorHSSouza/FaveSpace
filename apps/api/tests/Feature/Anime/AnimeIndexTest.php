<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_index_retorna_animes_paginados_em_resource(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Anime::factory()->count(3)->create();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'title', 'external_id', 'mal_id', 'source'],
            ],
            'meta' => ['current_page', 'per_page', 'total'],
            'links',
        ]);
        $response->assertJsonCount(3, 'data');
    }

    public function test_index_nao_retorna_animes_de_outro_provider(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        Anime::factory()->create([
            'title' => 'Jikan Anime',
            'source' => 'jikan',
            'external_id' => 1,
            'mal_id' => 1,
        ]);
        Anime::factory()->create([
            'title' => 'AniList Anime',
            'source' => 'anilist',
            'external_id' => 100,
            'mal_id' => 1,
        ]);

        config(['services.anime.provider' => 'jikan']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.title', 'Jikan Anime');
        $response->assertJsonPath('data.0.source', 'jikan');
    }

    public function test_show_de_outro_provider_retorna_404(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $anime = Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 99,
            'mal_id' => null,
        ]);

        config(['services.anime.provider' => 'jikan']);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/{$anime->id}")
            ->assertStatus(404);
    }
}
