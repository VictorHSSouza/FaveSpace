<?php

namespace Tests\Feature\AnimeList;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\AnimeListStatus;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListReviewVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_primeira_review_herda_lista_publica(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create();
        $status = AnimeListStatus::where('status', 'Watching')->first();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/list', [
            'anime_id' => $anime->id,
            'status_id' => $status->id,
            'progress' => 1,
            'score' => 8,
            'favorite' => false,
            'is_public' => true,
            'review' => 'Public review',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('anime_list_reviews', [
            'review' => 'Public review',
            'is_public' => true,
        ]);
    }

    public function test_primeira_review_em_lista_privada_fica_privada(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create();
        $status = AnimeListStatus::where('status', 'Watching')->first();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/list', [
            'anime_id' => $anime->id,
            'status_id' => $status->id,
            'progress' => 1,
            'score' => 8,
            'favorite' => false,
            'is_public' => false,
            'review' => 'Secret review',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('anime_list_reviews', [
            'review' => 'Secret review',
            'is_public' => false,
        ]);
    }

    public function test_update_pode_criar_review_privada_em_lista_publica(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);

        AnimeListReview::factory()->public()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'First public',
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'review' => 'Now private thoughts',
            'review_is_public' => false,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('anime_list_reviews', [
            'anime_list_id' => $animeList->id,
            'review' => 'First public',
            'is_public' => true,
        ]);
        $this->assertDatabaseHas('anime_list_reviews', [
            'anime_list_id' => $animeList->id,
            'review' => 'Now private thoughts',
            'is_public' => false,
        ]);
        $this->assertDatabaseCount('anime_list_reviews', 2);
    }

    public function test_tornar_lista_privada_forca_reviews_privadas(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);

        AnimeListReview::factory()->public()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Was public',
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'is_public' => false,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('anime_list_reviews', [
            'anime_list_id' => $animeList->id,
            'review' => 'Was public',
            'is_public' => false,
        ]);
    }

    public function test_lista_publica_nao_expoe_reviews_privadas(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $viewer->assignRole('user');
        $owner->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $owner->id,
            'is_public' => true,
        ]);

        AnimeListReview::factory()->public()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Visible',
        ]);
        AnimeListReview::factory()->private()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Hidden',
        ]);

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/anime/users/{$owner->id}/list");

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data.0.reviews');
        $response->assertJsonPath('data.0.reviews.0.review', 'Visible');
    }

    public function test_feed_nao_expoe_review_privada(): void
    {
        $user = User::factory()->create();
        $followed = User::factory()->create();
        $user->following()->attach($followed->id);

        $animeList = AnimeList::factory()->create([
            'user_id' => $followed->id,
            'is_public' => true,
        ]);

        AnimeListReview::factory()->private()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Should not appear',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/feed');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.review', null);
    }
}
