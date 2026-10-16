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

class AnimeListScoreHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_store_cria_entrada_no_historico_de_score(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create();
        $status = AnimeListStatus::where('status', 'Watching')->first();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/list', [
            'anime_id' => $anime->id,
            'status_id' => $status->id,
            'progress' => 1,
            'score' => 7,
            'favorite' => false,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.score', 7);
        $response->assertJsonCount(1, 'data.scores');
        $response->assertJsonPath('data.scores.0.score', 7);

        $this->assertDatabaseHas('anime_list_scores', [
            'anime_list_id' => $response->json('data.id'),
            'score' => 7,
        ]);
    }

    public function test_update_cria_nova_entrada_quando_score_muda(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'score' => 5,
        ]);
        $animeList->recordScoreHistory(5);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'score' => 9,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.score', 9);
        $response->assertJsonCount(2, 'data.scores');

        $this->assertDatabaseHas('anime_list_scores', [
            'anime_list_id' => $animeList->id,
            'score' => 5,
        ]);
        $this->assertDatabaseHas('anime_list_scores', [
            'anime_list_id' => $animeList->id,
            'score' => 9,
        ]);
        $this->assertDatabaseCount('anime_list_scores', 2);
    }

    public function test_update_nao_duplica_score_quando_valor_igual(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'score' => 8,
        ]);
        $animeList->recordScoreHistory(8);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'score' => 8,
            'progress' => 10,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.score', 8);
        $this->assertDatabaseCount('anime_list_scores', 1);
    }

    public function test_update_sem_score_nao_cria_historico(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'score' => 6,
        ]);
        $animeList->recordScoreHistory(6);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'progress' => 3,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseCount('anime_list_scores', 1);
    }
}
