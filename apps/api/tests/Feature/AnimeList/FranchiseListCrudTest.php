<?php

namespace Tests\Feature\AnimeList;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\User;
use App\Services\FranchiseService;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FranchiseListCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_store_cria_franchise_list_com_stubs_e_review(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $s1 = Anime::factory()->create([
            'title' => 'S1',
            'external_id' => 1,
            'mal_id' => 1,
            'start_date' => '2010-01-01',
        ]);
        $s2 = Anime::factory()->create([
            'title' => 'S2',
            'external_id' => 2,
            'mal_id' => 2,
            'start_date' => '2011-01-01',
        ]);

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
        $status = AnimeListStatus::where('status', 'Watching')->first();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $franchiseId,
            'status_id' => $status->id,
            'score' => 8,
            'favorite' => true,
            'is_public' => true,
            'review' => 'Great franchise!',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.franchise_id', $franchiseId);
        $response->assertJsonPath('data.score', 8);
        $response->assertJsonPath('data.score_manual', true);
        $response->assertJsonCount(2, 'data.seasons');
        $this->assertDatabaseHas('franchise_list_reviews', [
            'review' => 'Great franchise!',
            'is_public' => true,
        ]);
    }

    public function test_score_medio_quando_franchise_score_null(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $anime = Anime::factory()->create(['external_id' => 1, 'mal_id' => 1]);
        $franchiseId = $anime->fresh()->franchise_id;

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $franchiseId,
            'is_public' => true,
        ]);
        $response->assertStatus(201);
        $listId = $response->json('data.id');
        $seasonId = $response->json('data.seasons.0.id');

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasonId}", ['score' => 8])
            ->assertStatus(200);

        $show = $this->actingAs($user, 'sanctum')->getJson("/api/v1/anime/lists/{$listId}");
        $show->assertJsonPath('data.score', 8);
        $show->assertJsonPath('data.score_manual', false);
    }

    public function test_aceita_score_com_uma_casa_decimal(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $anime = Anime::factory()->create(['external_id' => 1, 'mal_id' => 1]);
        $franchiseId = $anime->fresh()->franchise_id;

        $create = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $franchiseId,
            'score' => 8.5,
            'is_public' => true,
        ]);
        $create->assertStatus(201);
        $create->assertJsonPath('data.score', 8.5);
        $create->assertJsonPath('data.score_manual', true);

        $listId = $create->json('data.id');
        $seasonId = $create->json('data.seasons.0.id');

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasonId}", ['score' => 9.5])
            ->assertStatus(200)
            ->assertJsonPath('data.score', 9.5);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/lists/{$listId}", ['score' => 8.55])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['score']);
    }

    public function test_completed_bloqueia_status_de_season(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $anime = Anime::factory()->create(['external_id' => 1, 'mal_id' => 1]);
        $franchiseId = $anime->fresh()->franchise_id;
        $completed = AnimeListStatus::where('status', 'Completed')->first();
        $watching = AnimeListStatus::where('status', 'Watching')->first();

        $create = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $franchiseId,
            'status_id' => $completed->id, 'review' => 'Completed franchise opinion',
        ]);
        $create->assertStatus(201);
        $listId = $create->json('data.id');
        $seasonId = $create->json('data.seasons.0.id');

        $this->assertSame($completed->id, $create->json('data.seasons.0.status_id'));

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasonId}", [
                'status_id' => $watching->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status_id']);
    }

    public function test_nao_permite_duplicar_franchise_list(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create(['external_id' => 1, 'mal_id' => 1]);
        $franchiseId = $anime->fresh()->franchise_id;

        FranchiseList::factory()->create([
            'user_id' => $user->id,
            'franchise_id' => $franchiseId,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/anime/lists', ['franchise_id' => $franchiseId])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['franchise_id']);
    }

    public function test_rebuild_mantem_franchise_id_estavel_e_sincroniza_stubs(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $s1 = Anime::factory()->create([
            'title' => 'Root',
            'external_id' => 10,
            'mal_id' => 10,
            'start_date' => '2010-01-01',
        ]);
        $stableFranchiseId = $s1->fresh()->franchise_id;

        $create = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $stableFranchiseId,
            'is_public' => true,
        ]);
        $create->assertStatus(201);
        $listId = $create->json('data.id');
        $this->assertCount(1, $create->json('data.seasons'));

        $s2 = Anime::factory()->create([
            'title' => 'Sequel',
            'external_id' => 11,
            'mal_id' => 11,
            'start_date' => '2011-01-01',
        ]);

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

        $this->assertSame($stableFranchiseId, $s1->fresh()->franchise_id);
        $this->assertSame($stableFranchiseId, $s2->fresh()->franchise_id);

        $show = $this->actingAs($user, 'sanctum')->getJson("/api/v1/anime/lists/{$listId}");
        $show->assertStatus(200);
        $show->assertJsonCount(2, 'data.seasons');
        $show->assertJsonPath('data.franchise_id', $stableFranchiseId);
    }
}
