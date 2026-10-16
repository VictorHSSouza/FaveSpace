<?php

namespace Tests\Feature\AnimeList;

use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListReviewManageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
    }

    public function test_update_altera_visibilidade_de_reviews_existentes_por_id(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);

        $publicReview = AnimeListReview::factory()->public()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Was public',
        ]);
        $privateReview = AnimeListReview::factory()->private()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Was private',
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'reviews' => [
                ['id' => $publicReview->id, 'is_public' => false],
                ['id' => $privateReview->id, 'is_public' => true],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('anime_list_reviews', [
            'id' => $publicReview->id,
            'is_public' => false,
        ]);
        $this->assertDatabaseHas('anime_list_reviews', [
            'id' => $privateReview->id,
            'is_public' => true,
        ]);
        $this->assertDatabaseCount('anime_list_reviews', 2);
    }

    public function test_review_de_outra_lista_no_update_retorna_422(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);
        $otherList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);

        $foreignReview = AnimeListReview::factory()->public()->create([
            'anime_list_id' => $otherList->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'reviews' => [
                ['id' => $foreignReview->id, 'is_public' => false],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reviews']);
    }

    public function test_lista_privada_forca_reviews_existentes_para_privado(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => false,
        ]);

        $review = AnimeListReview::factory()->private()->create([
            'anime_list_id' => $animeList->id,
            'review' => 'Private list review',
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/v1/anime/list/{$animeList->id}", [
            'reviews' => [
                ['id' => $review->id, 'is_public' => true],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('anime_list_reviews', [
            'id' => $review->id,
            'is_public' => false,
        ]);
    }

    public function test_dono_pode_deletar_review(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create(['user_id' => $user->id]);
        $review = AnimeListReview::factory()->create([
            'anime_list_id' => $animeList->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/anime/list/{$animeList->id}/reviews/{$review->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('anime_list_reviews', ['id' => $review->id]);
    }

    public function test_outro_usuario_nao_pode_deletar_review(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->assignRole('user');
        $other->assignRole('user');

        $animeList = AnimeList::factory()->create(['user_id' => $owner->id]);
        $review = AnimeListReview::factory()->create([
            'anime_list_id' => $animeList->id,
        ]);

        $response = $this->actingAs($other, 'sanctum')
            ->deleteJson("/api/v1/anime/list/{$animeList->id}/reviews/{$review->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('anime_list_reviews', ['id' => $review->id]);
    }

    public function test_delete_review_exige_autenticacao(): void
    {
        $animeList = AnimeList::factory()->create();
        $review = AnimeListReview::factory()->create([
            'anime_list_id' => $animeList->id,
        ]);

        $this->deleteJson("/api/v1/anime/list/{$animeList->id}/reviews/{$review->id}")
            ->assertStatus(401);
    }

    public function test_delete_review_de_outra_lista_retorna_404(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create(['user_id' => $user->id]);
        $otherList = AnimeList::factory()->create(['user_id' => $user->id]);
        $foreignReview = AnimeListReview::factory()->create([
            'anime_list_id' => $otherList->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/anime/list/{$animeList->id}/reviews/{$foreignReview->id}");

        $response->assertStatus(404);
        $this->assertDatabaseHas('anime_list_reviews', ['id' => $foreignReview->id]);
    }

    public function test_dono_pode_alterar_visibilidade_de_uma_review(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);
        $review = AnimeListReview::factory()->public()->create([
            'anime_list_id' => $animeList->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/list/{$animeList->id}/reviews/{$review->id}", [
                'is_public' => false,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.is_public', false);
        $this->assertDatabaseHas('anime_list_reviews', [
            'id' => $review->id,
            'is_public' => false,
        ]);
    }

    public function test_visibilidade_de_review_em_lista_privada_permanece_false(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => false,
        ]);
        $review = AnimeListReview::factory()->private()->create([
            'anime_list_id' => $animeList->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/list/{$animeList->id}/reviews/{$review->id}", [
                'is_public' => true,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.is_public', false);
        $this->assertDatabaseHas('anime_list_reviews', [
            'id' => $review->id,
            'is_public' => false,
        ]);
    }

    public function test_outro_usuario_nao_pode_alterar_visibilidade_de_review(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->assignRole('user');
        $other->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $owner->id,
            'is_public' => true,
        ]);
        $review = AnimeListReview::factory()->public()->create([
            'anime_list_id' => $animeList->id,
        ]);

        $response = $this->actingAs($other, 'sanctum')
            ->patchJson("/api/v1/anime/list/{$animeList->id}/reviews/{$review->id}", [
                'is_public' => false,
            ]);

        $response->assertStatus(403);
    }

    public function test_alterar_visibilidade_review_de_outra_lista_retorna_404(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $animeList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);
        $otherList = AnimeList::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);
        $foreignReview = AnimeListReview::factory()->public()->create([
            'anime_list_id' => $otherList->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/anime/list/{$animeList->id}/reviews/{$foreignReview->id}", [
                'is_public' => false,
            ]);

        $response->assertStatus(404);
    }
}
