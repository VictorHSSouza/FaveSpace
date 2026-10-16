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
                '*' => ['id', 'title', 'mal_id'],
            ],
            'meta' => ['current_page', 'per_page', 'total'],
            'links',
        ]);
        $response->assertJsonCount(3, 'data');
    }
}
