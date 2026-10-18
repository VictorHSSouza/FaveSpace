<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\Genre;
use App\Models\User;
use App\Services\FranchiseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FranchiseSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_franchise_search_por_titulo_de_temporada_e_genre(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $s1 = Anime::factory()->create([
            'title' => 'Franchise Root',
            'external_id' => 1,
            'mal_id' => 1,
            'start_date' => '2010-01-01',
            'is_adult' => false,
        ]);
        $s2 = Anime::factory()->create([
            'title' => 'Franchise Season Two',
            'external_id' => 2,
            'mal_id' => 2,
            'start_date' => '2011-01-01',
            'is_adult' => false,
        ]);
        Anime::factory()->create([
            'title' => 'Other Show',
            'external_id' => 3,
            'mal_id' => 3,
            'is_adult' => false,
        ]);

        $genre = Genre::create([
            'external_id' => 1,
            'mal_id' => 1,
            'source' => 'jikan',
            'name' => 'Adventure',
            'slug' => 'adventure',
        ]);
        $s2->genres()->attach($genre->id);

        DB::table('anime_relations')->insert([
            [
                'anime_id' => $s2->id,
                'related_anime_id' => $s1->id,
                'relation_type' => 'PREQUEL',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'anime_id' => $s1->id,
                'related_anime_id' => $s2->id,
                'relation_type' => 'SEQUEL',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        app(FranchiseService::class)->rebuild('jikan');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/franchises/search?q=Season%20Two&genre=Adventure&seasons_min=2');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.title', 'Franchise Root');
        $response->assertJsonPath('data.0.seasons_count', 2);
        $this->assertArrayNotHasKey('seasons', $response->json('data.0'));
    }

    public function test_franchise_search_vazio_retorna_404(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/franchises/search?q=DoesNotExist')
            ->assertStatus(404)
            ->assertJsonPath('message', 'No franchises found.');
    }
}
