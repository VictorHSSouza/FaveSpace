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

class AnimeSeriesAndHentaiFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_index_e_search_excluem_hentai_por_genre_e_is_adult(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $safe = Anime::factory()->create([
            'title' => 'Safe Anime',
            'external_id' => 1,
            'mal_id' => 1,
            'is_adult' => false,
        ]);

        $adultFlag = Anime::factory()->create([
            'title' => 'Adult Flag Anime',
            'external_id' => 2,
            'mal_id' => 2,
            'is_adult' => true,
        ]);

        $hentaiGenreAnime = Anime::factory()->create([
            'title' => 'Hentai Genre Anime',
            'external_id' => 3,
            'mal_id' => 3,
            'is_adult' => false,
        ]);

        $genre = Genre::create([
            'external_id' => 12,
            'mal_id' => 12,
            'source' => 'jikan',
            'name' => 'Hentai',
            'slug' => 'hentai',
        ]);
        $hentaiGenreAnime->genres()->attach($genre->id);

        $index = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime');
        $index->assertStatus(200);
        $index->assertJsonCount(1, 'data');
        $index->assertJsonPath('data.0.title', 'Safe Anime');

        $searchSafe = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?q=Safe');
        $searchSafe->assertStatus(200);
        $searchSafe->assertJsonPath('data.0.title', 'Safe Anime');

        $searchAdult = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?q=Adult%20Flag');
        $searchAdult->assertStatus(404);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/{$adultFlag->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Adult Flag Anime');
    }

    public function test_all_inclui_hentai(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        Anime::factory()->create([
            'title' => 'Safe Anime',
            'external_id' => 10,
            'mal_id' => 10,
            'is_adult' => false,
        ]);
        Anime::factory()->create([
            'title' => 'Adult Anime',
            'external_id' => 11,
            'mal_id' => 11,
            'is_adult' => true,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/all');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $titles = collect($response->json('data'))->pluck('title')->all();
        $this->assertContains('Safe Anime', $titles);
        $this->assertContains('Adult Anime', $titles);
    }

    public function test_franchises_retorna_um_por_grupo_sequel_e_exclui_hentai(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $s1 = Anime::factory()->create([
            'title' => 'Franchise S1',
            'external_id' => 100,
            'mal_id' => 100,
            'start_date' => '2010-01-01',
            'episodes' => 12,
            'score' => 8.0,
            'is_adult' => false,
        ]);
        $s2 = Anime::factory()->create([
            'title' => 'Franchise S2',
            'external_id' => 101,
            'mal_id' => 101,
            'start_date' => '2011-01-01',
            'episodes' => 13,
            'score' => 9.0,
            'is_adult' => false,
        ]);
        $s3 = Anime::factory()->create([
            'title' => 'Franchise S3',
            'external_id' => 102,
            'mal_id' => 102,
            'start_date' => '2012-01-01',
            'episodes' => 10,
            'score' => 7.0,
            'is_adult' => false,
        ]);
        $standalone = Anime::factory()->create([
            'title' => 'Standalone',
            'external_id' => 200,
            'mal_id' => 200,
            'start_date' => '2015-01-01',
            'is_adult' => false,
        ]);
        Anime::factory()->create([
            'title' => 'Adult Series',
            'external_id' => 300,
            'mal_id' => 300,
            'is_adult' => true,
        ]);

        $action = Genre::create([
            'external_id' => 1,
            'mal_id' => 1,
            'source' => 'jikan',
            'name' => 'Action',
            'slug' => 'action',
        ]);
        $s1->genres()->attach($action->id);
        $s2->genres()->attach($action->id);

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
            [
                'anime_id' => $s3->id,
                'related_anime_id' => $s2->id,
                'relation_type' => 'PREQUEL',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'anime_id' => $s2->id,
                'related_anime_id' => $s3->id,
                'relation_type' => 'SEQUEL',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        app(FranchiseService::class)->rebuild('jikan');

        $s1->refresh();
        $s2->refresh();
        $s3->refresh();

        $this->assertSame($s1->id, $s1->franchise_id);
        $this->assertSame($s1->id, $s2->franchise_id);
        $this->assertSame($s1->id, $s3->franchise_id);
        $this->assertSame($standalone->id, $standalone->fresh()->franchise_id);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/franchises');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'franchise_id',
                    'title',
                    'seasons_count',
                    'episodes_total',
                    'score_average',
                    'genres',
                    'tags',
                    'studios',
                ],
            ],
            'meta',
            'links',
        ]);

        $titles = collect($response->json('data'))->pluck('title')->all();
        $this->assertContains('Franchise S1', $titles);
        $this->assertContains('Standalone', $titles);
        $this->assertNotContains('Franchise S2', $titles);
        $this->assertNotContains('Franchise S3', $titles);
        $this->assertNotContains('Adult Series', $titles);

        $franchise = collect($response->json('data'))->firstWhere('title', 'Franchise S1');
        $this->assertSame(3, $franchise['seasons_count']);
        $this->assertSame(35, $franchise['episodes_total']);
        $this->assertEquals(8.0, $franchise['score_average']);
        $this->assertSame(['Action'], collect($franchise['genres'])->pluck('name')->all());
        $this->assertArrayNotHasKey('seasons', $franchise);
    }

    public function test_rebuild_franchises_command(): void
    {
        $a = Anime::factory()->create([
            'title' => 'A',
            'external_id' => 1,
            'mal_id' => 1,
            'start_date' => '2000-01-01',
        ]);
        $b = Anime::factory()->create([
            'title' => 'B',
            'external_id' => 2,
            'mal_id' => 2,
            'start_date' => '2001-01-01',
        ]);

        DB::table('anime_relations')->insert([
            'anime_id' => $b->id,
            'related_anime_id' => $a->id,
            'relation_type' => 'PREQUEL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('anime:rebuild-franchises', ['--source' => 'jikan'])
            ->assertSuccessful();

        $this->assertSame($a->id, $a->fresh()->franchise_id);
        $this->assertSame($a->id, $b->fresh()->franchise_id);
    }
}
