<?php

namespace Tests\Feature\AnimeList;

use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_dono_pode_atualizar_sua_entrada(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $completed = AnimeListStatus::where('status', 'Completed')->first();

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'progress' => 1,
            'score' => 5,
            'favorite' => false,
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'status_id' => $completed->id,
            'progress' => 12,
            'score' => 9,
            'favorite' => true,
            'is_public' => true,
            'review' => 'Finished!',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.progress', 12);
        $response->assertJsonPath('data.score', 9);
        $response->assertJsonPath('data.favorite', true);
        $response->assertJsonPath('data.is_public', true);

        $this->assertDatabaseHas('anime_list_reviews', [
            'anime_list_id' => $animeList->id,
            'review' => 'Finished!',
            'is_public' => true,
        ]);
        $this->assertDatabaseHas('anime_list_scores', [
            'anime_list_id' => $animeList->id,
            'score' => 9,
        ]);
    }

    public function test_outro_usuario_nao_pode_atualizar_entrada(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->assignRole('user');
        $other->assignRole('user');

        $animeList = AnimeList::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'score' => 1,
        ]);

        $response->assertStatus(403);
    }
}
