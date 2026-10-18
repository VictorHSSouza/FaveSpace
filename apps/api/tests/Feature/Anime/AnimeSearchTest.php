<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\Genre;
use App\Models\Studio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_usuario_pode_pesquisar_animes(): void
    {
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
        $response = $this->getJson('/api/v1/anime/search?q=One%20Piece');

        $response->assertStatus(401);
    }

    public function test_usuario_nao_pode_pesquisar_animes_inexistente(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?q=One%20Piece');

        $response->assertStatus(404);
        $response->assertJsonPath('message', 'No animes found.');
    }

    public function test_search_filtra_por_type_year_score_e_genre(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $match = Anime::factory()->create([
            'title' => 'Match Anime',
            'external_id' => 1,
            'mal_id' => 1,
            'type' => 'TV',
            'season_year' => 2020,
            'score' => 8.5,
            'is_adult' => false,
        ]);
        Anime::factory()->create([
            'title' => 'Other Anime',
            'external_id' => 2,
            'mal_id' => 2,
            'type' => 'Movie',
            'season_year' => 2010,
            'score' => 5.0,
            'is_adult' => false,
        ]);

        $genre = Genre::create([
            'external_id' => 1,
            'mal_id' => 1,
            'source' => 'jikan',
            'name' => 'Action',
            'slug' => 'action',
        ]);
        $match->genres()->attach($genre->id);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?type=TV&year=2020&score_min=8&genre=Action');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.title', 'Match Anime');
    }

    public function test_search_filtra_por_studio_e_ordena(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $a = Anime::factory()->create([
            'title' => 'Beta',
            'external_id' => 1,
            'mal_id' => 1,
            'score' => 7.0,
        ]);
        $b = Anime::factory()->create([
            'title' => 'Alpha',
            'external_id' => 2,
            'mal_id' => 2,
            'score' => 9.0,
        ]);

        $studio = Studio::create([
            'external_id' => 1,
            'source' => 'jikan',
            'name' => 'MAPPA',
            'is_animation_studio' => true,
        ]);
        $a->studios()->attach($studio->id, ['is_main' => true]);
        $b->studios()->attach($studio->id, ['is_main' => true]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?studio=MAPPA&sort=score&order=desc');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.title', 'Alpha');
        $response->assertJsonPath('data.1.title', 'Beta');
    }
}
