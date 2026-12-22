<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ListFavorited;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FavoriteApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        Notification::fake();
    }

    #[TestWith(['anime'])]
    #[TestWith(['franchise'])]
    #[TestWith(['list'])]
    public function test_favoritos_publicos_idempotentes_com_estado_e_remocao(string $type): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $anime = $list->franchise->representative;
        $url = match ($type) {
            'anime' => "/api/v1/anime/{$anime->id}",
            'franchise' => "/api/v1/anime/franchises/{$list->franchise_id}",
            'list' => "/api/v1/anime/lists/{$list->id}",
        };
        $this->actingAs($viewer, 'sanctum');
        $id = $this->postJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorites_count', 1)->json('data.favorite_id');
        $this->postJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorite_id', $id);
        $this->getJson($url)->assertOk()->assertJsonPath('data.favorites_count', 1)->assertJsonPath('data.viewer_favorited', true);
        $this->getJson('/api/v1/me/favorites/catalog?type='.$type)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->actingAs($list->user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.viewer_favorited', false)->assertJsonPath('data.favorites_count', 1);
        $this->actingAs($viewer, 'sanctum');
        $this->assertFalse($list->fresh()->favorite);
        if ($type === 'list') {
            Notification::assertSentToTimes($list->user, ListFavorited::class, 1);
        } else {
            Notification::assertNothingSent();
        }
        $this->deleteJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorites_count', 0);
        $this->deleteJson($url.'/favorite')->assertOk();
        $this->assertDatabaseCount('catalog_favorites', 0);
    }

    public function test_personagem_pode_ser_favoritado_e_some_se_ficar_so_em_obra_adulta(): void
    {
        [$list, , $viewer] = $this->fixture();
        $character = Character::factory()->create(['source' => 'jikan']);
        $url = "/api/v1/character/{$character->id}";
        $this->postJson($url.'/favorite')->assertUnauthorized();
        $this->actingAs($viewer, 'sanctum');
        $id = $this->postJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorites_count', 1)->json('data.favorite_id');
        $this->postJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorite_id', $id);
        $this->postJson($url.'/favorite', ['folder_id' => $viewer->favoriteFolders()->create(['name' => 'Lists'])->id])->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonPath('data.viewer_favorited', true)->assertJsonPath('data.favorites_count', 1);
        $this->postJson('/api/v1/character/lists', ['character_id' => $character->id, 'score' => 9, 'expected_review_id' => null])->assertCreated();
        $this->getJson('/api/v1/character/lists')->assertOk()->assertJsonPath('data.0.character.viewer_favorited', true);
        $this->getJson('/api/v1/me/favorites/catalog?type=character')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'character')->assertJsonPath('data.0.target.title', $character->name);
        $this->getJson('/api/v1/me/favorites/catalog?type=franchise')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($list->user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.viewer_favorited', false)->assertJsonPath('data.favorites_count', 1);

        $this->actingAs($viewer, 'sanctum');
        $character->animes()->attach(Anime::factory()->create(['is_adult' => true]), ['role' => 'MAIN']);
        $this->getJson('/api/v1/me/favorites/catalog')->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson($url.'/favorite')->assertNotFound();
        $character->animes()->detach();
        $this->deleteJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorites_count', 0);
        $this->assertDatabaseCount('catalog_favorites', 0);
        Notification::assertNothingSent();
    }

    #[TestWith(['franchise'])]
    #[TestWith(['anime'])]
    public function test_textos_salvos_sao_privados_sem_contadores_ou_notificacoes(string $type): void
    {
        [$list, $review, $viewer] = $this->fixture($type);
        $comment = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Comment']);
        $this->actingAs($viewer, 'sanctum');
        $url = "/api/v1/reviews/{$type}/{$review->id}";
        $id = $this->postJson($url.'/favorite')->assertOk()->assertJsonMissingPath('data.count')->json('data.favorite_id');
        $this->postJson($url.'/favorite')->assertOk()->assertJsonPath('data.favorite_id', $id);
        $commentId = $this->postJson("/api/v1/comments/{$comment->id}/favorite")->assertOk()->assertJsonMissingPath('data.count')->json('data.favorite_id');
        $this->getJson($url)->assertOk()->assertJsonPath('data.viewer_favorited', true)->assertJsonMissingPath('data.favorites_count');
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonPath($type === 'franchise' ? 'data.reviews.0.viewer_favorited' : 'data.seasons.0.reviews.0.viewer_favorited', true);
        $this->getJson($url.'/comments')->assertOk()->assertJsonPath('data.0.viewer_favorited', true)->assertJsonMissingPath('data.0.favorites_count');
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $commentId);
        $this->getJson('/api/v1/me/favorites/texts?type=comment')->assertOk()->assertJsonPath('meta.total', 1);
        Notification::assertNothingSent();
        $this->actingAs($list->user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.viewer_favorited', false);
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 0);
        $this->deleteJson("/api/v1/me/favorites/texts/{$id}")->assertNotFound();
        $this->actingAs($viewer, 'sanctum')->deleteJson("/api/v1/comments/{$comment->id}/favorite")->assertOk();
        $review->update(['is_public' => false]);
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 0);
        $this->deleteJson("/api/v1/me/favorites/texts/{$id}")->assertOk();
    }

    public function test_pastas_privadas_validacao_propriedade_e_preservacao_dos_favoritos(): void
    {
        [$list, , $viewer] = $this->fixture();
        $this->actingAs($viewer, 'sanctum');
        $folder = $this->postJson('/api/v1/favorite-folders', ['name' => '  Watch later  '])->assertCreated()->assertJsonPath('data.name', 'Watch later')->json('data.id');
        $this->postJson('/api/v1/favorite-folders', ['name' => 'Watch later'])->assertUnprocessable();
        $this->postJson('/api/v1/favorite-folders', ['name' => 'watch later'])->assertCreated();
        foreach (['', '   ', str_repeat('a', 101)] as $name) {
            $this->postJson('/api/v1/favorite-folders', ['name' => $name])->assertUnprocessable();
        }
        $second = $this->postJson('/api/v1/favorite-folders', ['name' => 'Another'])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/favorite-folders/{$second}", ['name' => 'Renamed'])->assertOk();
        $id = $this->postJson("/api/v1/anime/lists/{$list->id}/favorite", ['folder_id' => $folder])->assertOk()->json('data.favorite_id');
        $this->getJson("/api/v1/me/favorites/catalog?folder_id={$folder}")->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/favorite-folders/{$folder}")->assertOk()->assertJsonPath('data.favorites_count', 1);
        $this->patchJson("/api/v1/me/favorites/catalog/{$id}", ['folder_id' => $second])->assertOk();
        $this->patchJson("/api/v1/me/favorites/catalog/{$id}", ['folder_id' => null])->assertOk();
        $this->getJson('/api/v1/me/favorites/catalog?folder_id=0')->assertOk()->assertJsonPath('meta.total', 1);
        $this->patchJson("/api/v1/me/favorites/catalog/{$id}", ['folder_id' => $folder])->assertOk();
        $this->actingAs($list->user, 'sanctum')->getJson("/api/v1/favorite-folders/{$folder}")->assertNotFound();
        $this->patchJson("/api/v1/favorite-folders/{$folder}", ['name' => 'Stolen'])->assertNotFound();
        $this->deleteJson("/api/v1/favorite-folders/{$folder}")->assertNotFound();
        $this->patchJson("/api/v1/me/favorites/catalog/{$id}", ['folder_id' => null])->assertNotFound();
        $this->deleteJson("/api/v1/me/favorites/catalog/{$id}")->assertNotFound();
        $foreignFolder = $list->user->favoriteFolders()->create(['name' => 'Watch later']);
        $this->actingAs($viewer, 'sanctum')->patchJson("/api/v1/me/favorites/catalog/{$id}", ['folder_id' => $foreignFolder->id])->assertUnprocessable();
        $this->deleteJson("/api/v1/favorite-folders/{$folder}")->assertOk();
        $this->assertDatabaseHas('catalog_favorites', ['id' => $id, 'folder_id' => null]);
        $anime = $list->franchise->representative;
        $this->postJson("/api/v1/anime/{$anime->id}/favorite", ['folder_id' => $second])->assertUnprocessable();
        $animeFavorite = $this->postJson("/api/v1/anime/{$anime->id}/favorite")->assertOk()->json('data.favorite_id');
        $this->patchJson("/api/v1/me/favorites/catalog/{$animeFavorite}", ['folder_id' => $second])->assertUnprocessable();
    }

    #[TestWith(['private'])]
    #[TestWith(['hidden'])]
    #[TestWith(['block'])]
    #[TestWith(['reverse_block'])]
    #[TestWith(['adult'])]
    public function test_visibilidade_reavaliada_antes_da_paginacao(string $change): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $this->actingAs($viewer, 'sanctum');
        $catalog = $this->postJson("/api/v1/anime/lists/{$list->id}/favorite")->assertOk()->json('data.favorite_id');
        $text = $this->postJson("/api/v1/reviews/franchise/{$review->id}/favorite")->assertOk()->json('data.favorite_id');
        match ($change) {
            'private' => $list->update(['is_public' => false]),
            'hidden' => $review->forceFill(['hidden_at' => now()])->save(),
            'block' => DB::table('user_blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $list->user_id]),
            'reverse_block' => DB::table('user_blocks')->insert(['blocker_id' => $list->user_id, 'blocked_id' => $viewer->id]),
            'adult' => $list->franchise->representative->update(['is_adult' => true]),
        };
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/me/favorites/catalog')->assertOk()->assertJsonPath('meta.total', $change === 'hidden' ? 1 : 0);
        $this->deleteJson("/api/v1/me/favorites/texts/{$text}")->assertOk();
        $this->deleteJson("/api/v1/me/favorites/catalog/{$catalog}")->assertOk();
    }

    public function test_lista_privada_nao_pode_ser_favoritada_nem_pelo_proprietario(): void
    {
        [$list, , $viewer] = $this->fixture();
        $list->update(['is_public' => false, 'favorite' => true]);
        foreach ([$viewer, $list->user] as $user) {
            $this->actingAs($user, 'sanctum')->postJson("/api/v1/anime/lists/{$list->id}/favorite")->assertNotFound();
        }
        $this->assertDatabaseCount('catalog_favorites', 0);
        $this->assertTrue($list->fresh()->favorite);
    }

    public function test_autenticacao_verificacao_paginacao_e_consultas_limitadas(): void
    {
        [$list, , $viewer] = $this->fixture();
        $this->getJson('/api/v1/me/favorites/catalog')->assertUnauthorized();
        $viewer->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/anime/lists/{$list->id}/favorite")->assertForbidden();
        $viewer->markEmailAsVerified();
        $lists = FranchiseList::factory()->public()->count(28)->create(['user_id' => $list->user_id]);
        foreach ($lists as $item) {
            $item->catalogFavorites()->create(['user_id' => $viewer->id]);
        }
        DB::enableQueryLog();
        $page = $this->getJson('/api/v1/me/favorites/catalog')->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 28)->assertJsonPath('meta.per_page', 25);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(30, $queries, 'Catalog serialization must use bounded eager loading.');
        $this->assertSame($lists->last()->catalogFavorites()->first()->id, $page->json('data.0.id'));
        $this->getJson('/api/v1/me/favorites/catalog?page=2')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_salvamentos_de_comentarios_reavaliam_autor_raiz_e_moderacao(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $author = User::factory()->create();
        $root = $review->comments()->create(['user_id' => $author->id, 'body' => 'Root']);
        $reply = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => $root->id]);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/comments/{$reply->id}/favorite")->assertOk();
        $root->forceFill(['hidden_at' => now()])->save();
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson("/api/v1/comments/{$reply->id}/favorite")->assertNotFound();
        $root->forceFill(['hidden_at' => null])->save();
        DB::table('user_blocks')->insert(['blocker_id' => $author->id, 'blocked_id' => $viewer->id]);
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 0);
        DB::table('user_blocks')->delete();
        $reply->forceFill(['hidden_at' => now()])->save();
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_salvar_review_propria_privada_e_contar_pasta_apenas_com_listas_visiveis(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $folder = $viewer->favoriteFolders()->create(['name' => 'Private']);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/anime/lists/{$list->id}/favorite", ['folder_id' => $folder->id])->assertOk();
        $list->update(['is_public' => false]);
        $review->update(['is_public' => false]);
        $this->getJson("/api/v1/favorite-folders/{$folder->id}")->assertOk()->assertJsonPath('data.favorites_count', 0);
        $this->getJson("/api/v1/me/favorites/catalog?folder_id={$folder->id}")->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($list->user, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review->id}/favorite")->assertOk();
        $this->getJson('/api/v1/me/favorites/texts?type=franchise_review')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson('/api/v1/favorite-folders', ['name' => 'Private'])->assertCreated();
    }

    public function test_notificacao_de_lista_revalida_visibilidade_sem_copiar_texto(): void
    {
        [$list, , $viewer] = $this->fixture();
        $notification = new ListFavorited($list->id, $viewer->id);
        $this->assertTrue($notification->shouldSend($list->user, 'database'));
        $list->user->notifyNow($notification);
        $this->assertSame(['catalog_list_id' => $list->id, 'actor_id' => $viewer->id, 'action' => 'favorite'], $notification->toArray($list->user));
        // Exercise persisted inbox filtering independently from the notification fake.
        $list->user->notifications()->create(['id' => (string) Str::uuid(), 'type' => ListFavorited::class, 'data' => $notification->toArray($list->user), 'social_kind' => 'list_favorite', 'actor_id' => $viewer->id, 'franchise_list_id' => $list->id]);
        $this->actingAs($list->user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $list->update(['is_public' => false]);
        $this->assertFalse($notification->shouldSend($list->user, 'database'));
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
    }

    private function fixture(string $type = 'franchise'): array
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id, 'favorite' => false]);
        $target = $type === 'franchise' ? $list : AnimeList::factory()->create(['franchise_list_id' => $list->id]);

        return [$list, $target->reviews()->create(['review' => 'Public review', 'is_public' => true]), $viewer];
    }
}
