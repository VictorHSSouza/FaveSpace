<?php

namespace Tests\Feature;

use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\CharacterList;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ReviewSpoilerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_franchise_review_flag_follows_versions_without_conflicts(): void
    {
        $me = $this->user();
        $this->actingAs($me, 'sanctum');
        $list = $this->postJson('/api/v1/anime/lists', [
            'franchise_id' => Franchise::factory()->create()->id, 'status_id' => $this->statusId('Watching'),
            'visibility' => 'public', 'review' => 'O final muda tudo.', 'review_contains_spoilers' => true,
        ])->assertCreated()->assertJsonPath('data.reviews.0.contains_spoilers', true)->json('data');
        $id = $list['id'];
        $first = $list['reviews'][0]['id'];

        // Só o aviso, sem texto: atualiza a versão atual, sem versão nova e sem pedir expected_review_id.
        $this->patchJson("/api/v1/anime/lists/{$id}", ['review_contains_spoilers' => false])->assertOk()
            ->assertJsonPath('data.reviews.0.id', $first)
            ->assertJsonPath('data.reviews.0.contains_spoilers', false);
        $this->patchJson("/api/v1/anime/lists/{$id}", ['review_contains_spoilers' => true])->assertOk();

        // Texto novo sem o campo herda o aviso da versão atual.
        $this->patchJson("/api/v1/anime/lists/{$id}", ['review' => 'Revi e continua ótimo.', 'expected_review_id' => $first])->assertOk()
            ->assertJsonPath('data.reviews.0.version_number', 2)
            ->assertJsonPath('data.reviews.0.contains_spoilers', true);
        $second = FranchiseList::find($id)->reviewPublication->currentId();

        // Texto novo com o campo desligado vale só para a versão nova.
        $this->patchJson("/api/v1/anime/lists/{$id}", ['review' => 'Sem detalhes agora.', 'expected_review_id' => $second, 'review_contains_spoilers' => false])->assertOk()
            ->assertJsonPath('data.reviews.0.contains_spoilers', false);

        $history = $this->getJson("/api/v1/anime/lists/{$id}/history/reviews")->assertOk()->json('data');
        $this->assertSame([false, true, true], array_column($history, 'contains_spoilers'));

        $this->patchJson("/api/v1/anime/lists/{$id}", ['review_contains_spoilers' => 'talvez'])
            ->assertUnprocessable()->assertJsonValidationErrors('review_contains_spoilers');
    }

    public function test_season_reviews_keep_their_own_flag(): void
    {
        $me = $this->user();
        $this->actingAs($me, 'sanctum');
        $id = $this->postJson('/api/v1/anime/lists', [
            'franchise_id' => Franchise::factory()->create()->id, 'status_id' => $this->statusId('Watching'), 'visibility' => 'public',
        ])->assertCreated()->json('data.id');
        $season = FranchiseList::find($id)->seasons()->firstOrFail();

        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season->id}", [
            'review' => 'A temporada termina com uma morte.', 'expected_review_id' => null, 'review_contains_spoilers' => true,
        ])->assertOk();

        $review = $season->reviews()->firstOrFail();
        $this->assertTrue($review->contains_spoilers);
        $this->getJson("/api/v1/anime/lists/{$id}/seasons/{$season->id}/history/reviews")->assertOk()
            ->assertJsonPath('data.0.contains_spoilers', true);
    }

    public function test_character_flag_change_does_not_bump_the_feed(): void
    {
        $me = $this->user();
        $this->actingAs($me, 'sanctum');
        $list = $this->postJson('/api/v1/character/lists', [
            'character_id' => Character::factory()->create()->id, 'review' => 'Ela morre no fim.', 'expected_review_id' => null,
            'visibility' => 'public', 'review_contains_spoilers' => true,
        ])->assertCreated()->assertJsonPath('data.reviews.0.contains_spoilers', true)->json('data');

        $before = CharacterList::find($list['id'])->review_updated_at;
        $this->travel(5)->minutes();
        $this->patchJson('/api/v1/character/lists/'.$list['id'], ['review_contains_spoilers' => false])->assertOk()
            ->assertJsonPath('data.reviews.0.id', $list['reviews'][0]['id'])
            ->assertJsonPath('data.reviews.0.contains_spoilers', false);
        $this->assertEquals($before, CharacterList::find($list['id'])->review_updated_at);
    }

    public function test_feed_and_saved_texts_expose_the_flag(): void
    {
        $owner = $this->user();
        $viewer = $this->user();
        $viewer->following()->attach($owner);
        $this->actingAs($owner, 'sanctum');
        $review = $this->postJson('/api/v1/anime/lists', [
            'franchise_id' => Franchise::factory()->create()->id, 'status_id' => $this->statusId('Watching'),
            'visibility' => 'public', 'review' => 'O vilão é o pai dele.', 'review_contains_spoilers' => true,
        ])->assertCreated()->json('data.reviews.0.id');

        $this->actingAs($viewer, 'sanctum');
        $this->getJson('/api/v1/feed')->assertOk()
            ->assertJsonPath('data.0.type', 'franchise_list_update')
            ->assertJsonPath('data.0.review_contains_spoilers', true);
        $this->postJson("/api/v1/reviews/franchise/{$review}/favorite")->assertOk();
        $this->getJson('/api/v1/me/favorites/texts?type=franchise_review')->assertOk()
            ->assertJsonPath('data.0.target.contains_spoilers', true);
    }

    public function test_reader_preference_is_stored_in_the_account(): void
    {
        // Como numa requisição real, o usuário vem do banco, com o valor padrão da coluna.
        $me = $this->user()->fresh();
        $this->actingAs($me, 'sanctum');

        $this->getJson('/api/v1/me/privacy')->assertOk()->assertJsonPath('data.show_spoilers', false);
        $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('show_spoilers', false);

        $this->patchJson('/api/v1/me/privacy', ['show_spoilers' => true])->assertOk()
            ->assertJsonPath('data.show_spoilers', true)
            ->assertJsonPath('data.visibility', 'public');
        $this->actingAs($me->fresh(), 'sanctum')->getJson('/api/v1/user')->assertOk()->assertJsonPath('show_spoilers', true);

        $this->patchJson('/api/v1/me/privacy', ['show_spoilers' => 'sim'])->assertUnprocessable()->assertJsonValidationErrors('show_spoilers');
        $this->assertTrue($me->fresh()->show_spoilers);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function statusId(string $status): int
    {
        return AnimeListStatus::query()->where('status', $status)->value('id');
    }
}
