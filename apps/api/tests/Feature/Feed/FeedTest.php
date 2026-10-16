<?php

namespace Tests\Feature\Feed;

use App\Models\AnimeList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_feed_vazio_sem_follows(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/feed');

        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');
    }

    public function test_feed_mostra_listas_publicas_de_usuarios_seguidos(): void
    {
        $user = User::factory()->create();
        $followed = User::factory()->create();
        $user->following()->attach($followed->id);

        AnimeList::factory()->create([
            'user_id' => $followed->id,
            'is_public' => true,
        ]);
        AnimeList::factory()->create([
            'user_id' => $followed->id,
            'is_public' => false,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/feed');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.type', 'anime_list_update');
    }

    public function test_feed_exige_autenticacao(): void
    {
        $this->getJson('/api/v1/feed')->assertStatus(401);
    }
}
