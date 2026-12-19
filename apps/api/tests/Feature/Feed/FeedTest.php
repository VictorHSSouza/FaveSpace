<?php

namespace Tests\Feature\Feed;

use App\Models\FranchiseList;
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
        config(['services.anime.provider' => 'jikan']);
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
        $user->assignRole('user');
        $followed = User::factory()->create(['avatar' => 'https://example.com/avatar.png']);
        $user->following()->attach($followed->id);

        FranchiseList::factory()->public()->create([
            'user_id' => $followed->id,
        ]);
        FranchiseList::factory()->create([
            'user_id' => $followed->id,
            'is_public' => false,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/feed');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.type', 'franchise_list_update');
        $response->assertJsonPath('data.0.user.avatar', $followed->avatar);
    }

    public function test_feed_traz_curtidas_comentarios_e_estado_do_leitor_na_resenha(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $followed = User::factory()->create();
        $followed->assignRole('user');
        $other = User::factory()->create();
        $other->assignRole('user');
        $user->following()->attach($followed->id);
        $list = FranchiseList::factory()->public()->create(['user_id' => $followed->id]);
        $review = $list->reviews()->create(['review' => 'Ótimo', 'is_public' => true]);
        $review->interactions()->create(['user_id' => $other->id, 'kind' => 'like']);
        $review->comments()->create(['user_id' => $other->id, 'body' => 'Concordo']);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/feed')->assertOk()
            ->assertJsonPath('data.0.review_id', $review->id)
            ->assertJsonPath('data.0.review_likes_count', 1)
            ->assertJsonPath('data.0.review_comments_count', 1)
            ->assertJsonPath('data.0.review_viewer_liked', false)
            ->assertJsonPath('data.0.review_viewer_saved', false);

        $this->postJson("/api/v1/reviews/franchise/{$review->id}/like")->assertOk()->assertJsonPath('data.count', 2);
        $this->postJson("/api/v1/reviews/franchise/{$review->id}/favorite")->assertOk();
        $this->getJson('/api/v1/feed')
            ->assertJsonPath('data.0.review_likes_count', 2)
            ->assertJsonPath('data.0.review_viewer_liked', true)
            ->assertJsonPath('data.0.review_viewer_saved', true);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()
            ->assertJsonPath('data.reviews.0.viewer_liked', true)
            ->assertJsonPath('data.reviews.0.likes_count', 2);
        $this->getJson("/api/v1/reviews/franchise/{$review->id}/comments")->assertOk()
            ->assertJsonPath('data.0.user.avatar', $other->avatar);
    }

    public function test_feed_exige_autenticacao(): void
    {
        $this->getJson('/api/v1/feed')->assertStatus(401);
    }
}
