<?php

namespace Tests\Feature\AnimeList;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_usuario_pode_adicionar_anime_na_lista(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create();
        $status = AnimeListStatus::where('status', 'Watching')->first();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/list', [
            'anime_id' => $anime->id,
            'status_id' => $status->id,
            'progress' => 5,
            'score' => 8,
            'favorite' => true,
            'is_public' => true,
            'review' => 'Great anime!',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.anime_id', $anime->id);
        $response->assertJsonPath('data.score', 8);
        $this->assertDatabaseHas('anime_lists', [
            'user_id' => $user->id,
            'anime_id' => $anime->id,
        ]);
        $this->assertDatabaseHas('anime_list_reviews', [
            'review' => 'Great anime!',
            'is_public' => true,
        ]);
        $this->assertDatabaseHas('anime_list_scores', [
            'score' => 8,
        ]);
    }

    public function test_store_valida_campos_obrigatorios(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/list', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['anime_id', 'status_id', 'progress', 'score', 'favorite']);
    }

    public function test_usuario_nao_pode_adicionar_mesmo_anime_duas_vezes(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create();
        $status = AnimeListStatus::where('status', 'Watching')->first();

        AnimeList::factory()->create([
            'user_id' => $user->id,
            'anime_id' => $anime->id,
            'status_id' => $status->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/list', [
            'anime_id' => $anime->id,
            'status_id' => $status->id,
            'progress' => 1,
            'score' => 7,
            'favorite' => false,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['anime_id']);
    }

    public function test_store_exige_autenticacao(): void
    {
        $response = $this->postJson('/api/v1/anime/list', []);
        $response->assertStatus(401);
    }
}
