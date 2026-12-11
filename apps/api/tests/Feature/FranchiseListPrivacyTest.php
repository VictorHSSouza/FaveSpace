<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FranchiseListPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_visitante_recebe_somente_reviews_publicas_no_detalhe_e_listagem(): void
    {
        $list = $this->listWithReviews();
        $visitor = User::factory()->create();
        $visitor->assignRole('user');

        $this->actingAs($visitor, 'sanctum')
            ->getJson("/api/v1/anime/lists/{$list->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.reviews')
            ->assertJsonCount(0, 'data.seasons.0.reviews')
            ->assertJsonMissing(['review' => 'Public franchise review'])
            ->assertJsonMissing(['review' => 'Private franchise review']);

        $this->getJson("/api/v1/anime/lists/{$list->id}/history/reviews")->assertOk()->assertJsonPath('total', 1)
            ->assertJsonFragment(['review' => 'Public franchise review']);

        $this->getJson("/api/v1/anime/users/{$list->user_id}/lists")
            ->assertOk()
            ->assertJsonMissing(['review' => 'Private franchise review'])
            ->assertJsonMissing(['review' => 'Private season review']);
    }

    public function test_proprietario_recebe_reviews_privadas(): void
    {
        $list = $this->listWithReviews();

        $this->actingAs($list->user, 'sanctum')
            ->getJson("/api/v1/anime/lists/{$list->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.reviews')
            ->assertJsonCount(1, 'data.seasons.0.reviews')
            ->assertJsonFragment(['review' => 'Private franchise review'])
            ->assertJsonFragment(['review' => 'Private season review']);
    }

    public function test_lista_privada_e_protegida_de_visitantes_e_anonimos(): void
    {
        $list = $this->listWithReviews();
        $list->update(['is_public' => false]);
        $visitor = User::factory()->create();
        $visitor->assignRole('user');

        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertUnauthorized();
        $this->actingAs($visitor, 'sanctum')
            ->getJson("/api/v1/anime/lists/{$list->id}")->assertForbidden();
    }

    public function test_get_nao_cria_temporadas_para_listas_da_franquia(): void
    {
        $list = $this->listWithReviews();
        $newAnime = Anime::factory()->create(['franchise_id' => $list->franchise_id]);

        $this->actingAs($list->user, 'sanctum')
            ->getJson("/api/v1/anime/lists/{$list->id}")->assertOk();

        $this->assertDatabaseMissing('anime_lists', [
            'franchise_list_id' => $list->id,
            'anime_id' => $newAnime->id,
        ]);
    }

    public function test_visitante_nao_altera_ou_exclui_reviews_de_outro_usuario(): void
    {
        $list = $this->listWithReviews();
        $visitor = User::factory()->create();
        $visitor->assignRole('user');
        $review = $list->reviews()->first();

        $this->actingAs($visitor, 'sanctum')
            ->patchJson("/api/v1/anime/lists/{$list->id}/reviews/{$review->id}", ['is_public' => false])
            ->assertForbidden();
        $this->deleteJson("/api/v1/anime/lists/{$list->id}/reviews/{$review->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('franchise_list_reviews', ['id' => $review->id, 'is_public' => true]);
    }

    public function test_review_e_temporada_precisam_pertencer_a_lista(): void
    {
        $list = $this->listWithReviews();
        $otherList = $this->listWithReviews();
        $review = $otherList->reviews()->first();
        $season = $otherList->seasons()->first();
        $seasonReview = $season->reviews()->first();

        $this->actingAs($list->user, 'sanctum')
            ->patchJson("/api/v1/anime/lists/{$list->id}/reviews/{$review->id}", ['is_public' => false])
            ->assertNotFound();
        $this->deleteJson("/api/v1/anime/lists/{$list->id}/reviews/{$review->id}")->assertNotFound();
        $this->patchJson("/api/v1/anime/lists/{$list->id}/seasons/{$season->id}", ['score' => 5])
            ->assertNotFound();
        $this->patchJson("/api/v1/anime/lists/{$list->id}/seasons/{$season->id}/reviews/{$seasonReview->id}", ['is_public' => false])
            ->assertNotFound();
        $this->deleteJson("/api/v1/anime/lists/{$list->id}/seasons/{$season->id}/reviews/{$seasonReview->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('anime_list_reviews', ['id' => $seasonReview->id, 'is_public' => true]);
    }

    public function test_feed_nao_revela_review_privada(): void
    {
        $list = $this->listWithReviews();
        $visitor = User::factory()->create();
        $visitor->following()->attach($list->user_id);

        $this->actingAs($visitor, 'sanctum')->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonPath('data.0.review', null)
            ->assertJsonMissing(['review' => 'Private franchise review']);
    }

    public function test_formato_card_traz_a_resenha_atual_sem_contadores_e_respeita_a_privacidade(): void
    {
        $list = $this->listWithReviews();

        $own = $this->actingAs($list->user, 'sanctum')->getJson('/api/v1/anime/lists?view=card')->assertOk()
            ->assertJsonCount(1, 'data.0.reviews')->assertJsonPath('data.0.reviews.0.review', 'Private franchise review')
            ->assertJsonCount(1, 'data.0.seasons');
        foreach (['scores', 'review_publication_id'] as $heavy) {
            $this->assertArrayNotHasKey($heavy, $own->json('data.0'));
        }
        $this->assertArrayNotHasKey('reviews', $own->json('data.0.seasons.0'));

        $visitor = User::factory()->create();
        $visitor->assignRole('user');
        $this->actingAs($visitor, 'sanctum')->getJson("/api/v1/anime/users/{$list->user_id}/lists?view=card")->assertOk()
            ->assertJsonMissing(['review' => 'Private franchise review']);
    }

    private function listWithReviews(): FranchiseList
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $season = AnimeList::factory()->create(['franchise_list_id' => $list->id]);
        $list->reviews()->createMany([
            ['review' => 'Public franchise review', 'is_public' => true],
            ['review' => 'Private franchise review', 'is_public' => false],
        ]);
        $season->reviews()->createMany([
            ['review' => 'Public season review', 'is_public' => true],
            ['review' => 'Private season review', 'is_public' => false],
        ]);

        return $list;
    }
}
