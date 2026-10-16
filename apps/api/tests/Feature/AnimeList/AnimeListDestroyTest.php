<?php

namespace Tests\Feature\AnimeList;

use App\Models\AnimeList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListDestroyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_dono_pode_remover_entrada(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $animeList = AnimeList::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/anime/list/{$animeList->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('anime_lists', ['id' => $animeList->id]);
    }

    public function test_outro_usuario_nao_pode_remover_entrada(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->assignRole('user');
        $other->assignRole('user');

        $animeList = AnimeList::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other, 'sanctum')
            ->deleteJson("/api/v1/anime/list/{$animeList->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('anime_lists', ['id' => $animeList->id]);
    }

    public function test_destroy_exige_autenticacao(): void
    {
        $animeList = AnimeList::factory()->create();

        $response = $this->deleteJson("/api/v1/anime/list/{$animeList->id}");

        $response->assertStatus(401);
    }
}
