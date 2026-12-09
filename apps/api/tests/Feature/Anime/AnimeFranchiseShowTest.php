<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\Description;
use App\Models\Genre;
use App\Models\Studio;
use App\Models\Tag;
use App\Models\User;
use App\Services\FranchiseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnimeFranchiseShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_franchise_lista_temporadas_e_agrega_generos_tags_estudios(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $s1 = Anime::factory()->create([
            'title' => 'Franchise S1',
            'external_id' => 100,
            'mal_id' => 100,
            'start_date' => '2010-01-01',
            'season_year' => 2010,
            'episodes' => 12,
            'score' => 8.0,
            'popularity' => 1000,
            'is_adult' => false,
        ]);
        Description::factory()->for($s1, 'describable')->create(['text' => 'Root synopsis']);
        $s2 = Anime::factory()->create([
            'title' => 'Franchise S2',
            'external_id' => 101,
            'mal_id' => 101,
            'start_date' => '2011-01-01',
            'end_date' => '2011-06-01',
            'season_year' => 2011,
            'episodes' => 13,
            'score' => 9.0,
            'popularity' => 2000,
            'is_adult' => false,
        ]);

        $action = Genre::create([
            'external_id' => 1,
            'mal_id' => 1,
            'source' => 'jikan',
            'name' => 'Action',
            'slug' => 'action',
        ]);
        $drama = Genre::create([
            'external_id' => 2,
            'mal_id' => 2,
            'source' => 'jikan',
            'name' => 'Drama',
            'slug' => 'drama',
        ]);
        $s1->genres()->attach($action->id);
        $s2->genres()->attach([$action->id, $drama->id]);

        $tagA = Tag::create([
            'external_id' => 10,
            'source' => 'jikan',
            'name' => 'Martial Arts',
            'category' => 'Theme',
            'is_adult' => false,
        ]);
        $tagB = Tag::create([
            'external_id' => 11,
            'source' => 'jikan',
            'name' => 'School',
            'category' => 'Theme',
            'is_adult' => false,
        ]);
        $s1->tags()->attach($tagA->id, ['rank' => 60, 'is_media_spoiler' => false]);
        $s2->tags()->attach($tagA->id, ['rank' => 80, 'is_media_spoiler' => false]);
        $s2->tags()->attach($tagB->id, ['rank' => 50, 'is_media_spoiler' => false]);

        $studio = Studio::create([
            'external_id' => 50,
            'source' => 'jikan',
            'name' => 'MAPPA',
            'is_animation_studio' => true,
        ]);
        $s1->studios()->attach($studio->id, ['is_main' => true]);
        $s2->studios()->attach($studio->id, ['is_main' => false]);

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

        $franchiseId = $s1->fresh()->franchise_id;

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$franchiseId}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $franchiseId);
        $response->assertJsonPath('data.title', 'Franchise S1');
        $response->assertJsonPath('data.description.text', 'Root synopsis');
        $response->assertJsonPath('data.seasons_count', 2);
        $response->assertJsonPath('data.episodes_total', 25);
        $response->assertJsonPath('data.score_average', 8.5);
        $response->assertJsonPath('data.popularity_max', 2000);
        $response->assertJsonPath('data.year_start', 2010);
        $response->assertJsonPath('data.year_end', 2011);
        $response->assertJsonCount(2, 'data.seasons');
        $response->assertJsonPath('data.seasons.0.title', 'Franchise S1');
        $response->assertJsonPath('data.seasons.1.title', 'Franchise S2');

        $genreNames = collect($response->json('data.genres'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Action', 'Drama'], $genreNames);

        $tags = collect($response->json('data.tags'))->keyBy('name');
        $this->assertSame(80, $tags['Martial Arts']['rank']);
        $this->assertArrayHasKey('School', $tags->all());

        $response->assertJsonPath('data.studios.0.name', 'MAPPA');
        $response->assertJsonPath('data.studios.0.is_main', true);

        // IDs de anime nao sao aliases de IDs de franquia.
        $viaSeason = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$s2->fresh()->id}");
        $viaSeason->assertStatus(404);
    }

    public function test_franchise_informa_a_entrada_da_biblioteca_de_quem_ve(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $visitor = User::factory()->create();
        $visitor->assignRole('user');

        $anime = Anime::factory()->create(['external_id' => 300, 'mal_id' => 300]);
        app(FranchiseService::class)->rebuild('jikan');
        $franchiseId = $anime->fresh()->franchise_id;

        $listId = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/anime/lists', ['franchise_id' => $franchiseId])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$franchiseId}")
            ->assertOk()
            ->assertJsonPath('data.viewer_list_id', $listId);

        $this->actingAs($visitor, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$franchiseId}")
            ->assertOk()
            ->assertJsonPath('data.viewer_list_id', null);

        $this->actingAs($visitor, 'sanctum')
            ->getJson('/api/v1/anime/franchises')
            ->assertOk()
            ->assertJsonMissingPath('data.0.viewer_list_id');
    }

    public function test_franquias_separadas_por_corte_aparecem_como_relacionadas(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $first = Anime::factory()->create(['external_id' => 310, 'mal_id' => 310, 'type' => 'TV', 'start_date' => '2002-10-03']);
        $second = Anime::factory()->create(['external_id' => 311, 'mal_id' => 311, 'type' => 'TV', 'start_date' => '2017-04-05']);
        DB::table('anime_relations')->insert([
            ['anime_id' => $first->id, 'related_anime_id' => $second->id, 'relation_type' => 'SEQUEL'],
            ['anime_id' => $second->id, 'related_anime_id' => $first->id, 'relation_type' => 'PREQUEL'],
        ]);
        config(['franchise_splits.jikan' => ['cuts' => [[310, 311, 'Primeira ↔ segunda']], 'separate' => []]]);
        app(FranchiseService::class)->rebuild('jikan');
        $firstFranchise = $first->fresh()->franchise_id;
        $secondFranchise = $second->fresh()->franchise_id;
        $this->assertNotSame($firstFranchise, $secondFranchise);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$firstFranchise}")
            ->assertOk()
            ->assertJsonCount(1, 'data.related_franchises')
            ->assertJsonPath('data.related_franchises.0.id', $secondFranchise)
            ->assertJsonPath('data.related_franchises.0.relation', 'sequel')
            ->assertJsonPath('data.related_franchises.0.year', 2017);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$secondFranchise}")
            ->assertOk()
            ->assertJsonPath('data.related_franchises.0.id', $firstFranchise)
            ->assertJsonPath('data.related_franchises.0.relation', 'prequel');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/franchises')
            ->assertOk()
            ->assertJsonMissingPath('data.0.related_franchises');
    }

    public function test_series_fora_da_linha_principal_vem_marcadas_como_spin_off(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $make = fn (int $id, string $type, string $date, int $episodes) => Anime::factory()->create([
            'external_id' => $id, 'mal_id' => $id, 'type' => $type, 'start_date' => $date, 'episodes' => $episodes,
        ]);
        $first = $make(400, 'TV', '2002-10-03', 220);
        $second = $make(401, 'TV', '2007-02-15', 500);
        $remake = $make(402, 'TV', '2009-04-05', 64);
        $chibi = $make(403, 'TV', '2012-04-03', 51);
        $short = $make(404, 'TV_SHORT', '2016-04-04', 11);
        $shortSequel = $make(405, 'ONA', '2021-01-11', 13);
        $movie = $make(406, 'MOVIE', '2004-08-21', 1);
        DB::table('anime_relations')->insert([
            ['anime_id' => $first->id, 'related_anime_id' => $second->id, 'relation_type' => 'SEQUEL'],
            ['anime_id' => $remake->id, 'related_anime_id' => $first->id, 'relation_type' => 'ALTERNATIVE'],
            ['anime_id' => $chibi->id, 'related_anime_id' => $second->id, 'relation_type' => 'PARENT'],
            ['anime_id' => $second->id, 'related_anime_id' => $chibi->id, 'relation_type' => 'OTHER'],
            ['anime_id' => $short->id, 'related_anime_id' => $first->id, 'relation_type' => 'PARENT'],
            ['anime_id' => $shortSequel->id, 'related_anime_id' => $short->id, 'relation_type' => 'PREQUEL'],
            ['anime_id' => $first->id, 'related_anime_id' => $movie->id, 'relation_type' => 'SIDE_STORY'],
        ]);
        app(FranchiseService::class)->rebuild('jikan');
        $franchiseId = $first->fresh()->franchise_id;
        $this->assertSame($first->id, $first->fresh()->franchise->representative_anime_id);

        $expected = [400 => false, 401 => false, 402 => false, 403 => true, 404 => true, 405 => true, 406 => false];
        $seasons = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$franchiseId}")
            ->assertOk()
            ->json('data.seasons');
        $this->assertSame($expected, collect($seasons)->sortBy('external_id')->pluck('spin_off', 'external_id')->all());

        $created = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/anime/lists', ['franchise_id' => $franchiseId])
            ->assertCreated();
        $this->assertSame($expected, collect($created->json('data.seasons'))->sortBy('anime.external_id')->pluck('anime.spin_off', 'anime.external_id')->all());

        $entry = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/lists/'.$created->json('data.id'))
            ->assertOk();
        $this->assertSame($expected, collect($entry->json('data.seasons'))->sortBy('anime.external_id')->pluck('anime.spin_off', 'anime.external_id')->all());

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/franchises')
            ->assertOk()
            ->assertJsonMissingPath('data.0.seasons');
    }

    public function test_franchise_inexistente_retorna_404(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/franchises/99999')
            ->assertStatus(404);
    }
}
