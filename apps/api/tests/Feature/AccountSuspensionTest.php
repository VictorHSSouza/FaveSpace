<?php

namespace Tests\Feature;

use App\Models\AnimeVideo;
use App\Models\FranchiseList;
use App\Models\ModerationEvent;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountSuspensionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_suspensao_revoga_acessos_e_reativacao_restaura_conteudo_e_contadores(): void
    {
        [$admin, $owner, $viewer] = $this->users();
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $review = $list->reviews()->create(['review' => 'Public', 'is_public' => true]);
        $otherList = FranchiseList::factory()->public()->create(['user_id' => $viewer->id]);
        $otherReview = $otherList->reviews()->create(['review' => 'Other', 'is_public' => true]);
        $comment = $otherReview->comments()->create(['user_id' => $owner->id, 'body' => 'Suspended author']);
        $otherReview->interactions()->create(['user_id' => $owner->id, 'kind' => 'like']);
        $favorite = $list->franchise->representative->catalogFavorites()->create(['user_id' => $owner->id]);
        $viewer->following()->attach($owner->id);
        $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $owner->id, 'like'));
        $owner->createToken('device');
        DB::table('sessions')->insert(['id' => 'session-to-revoke', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        $url = "/api/v1/moderation/users/{$owner->id}/suspension";
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['suspended' => true, 'reason' => '  Spam  '])->assertOk()->assertJsonPath('data.suspended', true);
        $this->patchJson($url, ['suspended' => true, 'reason' => 'Repeated'])->assertOk();
        $this->assertDatabaseCount('moderation_events', 1);
        $this->assertDatabaseHas('moderation_events', ['reason' => 'Spam', 'user_original_id' => $owner->id]);
        $this->assertSame(0, $owner->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'session-to-revoke']);
        $this->postJson('/api/v1/login', ['email' => $owner->email, 'password' => 'password'])->assertForbidden();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/profile/me')->assertForbidden();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/profile/{$owner->id}")->assertNotFound();
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertNotFound();
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertNotFound();
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/v1/reviews/franchise/{$otherReview->id}")->assertOk()->assertJsonPath('data.comments_count', 0)->assertJsonPath('data.likes_count', 0);
        $this->getJson("/api/v1/anime/{$list->franchise->representative_anime_id}")->assertOk()->assertJsonPath('data.favorites_count', 0);
        $this->getJson('/api/v1/profile/me')->assertOk()->assertJsonPath('data.following_count', 0);
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['suspended' => false, 'reason' => 'Appeal accepted'])->assertOk();
        $this->assertDatabaseCount('moderation_events', 2);
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/lists/{$list->id}")->assertOk();
        $this->getJson("/api/v1/reviews/franchise/{$otherReview->id}")->assertOk()->assertJsonPath('data.comments_count', 1)->assertJsonPath('data.likes_count', 1);
        $this->getJson("/api/v1/anime/{$list->franchise->representative_anime_id}")->assertOk()->assertJsonPath('data.favorites_count', 1);
        $this->assertDatabaseHas('catalog_favorites', ['id' => $favorite->id]);
        $this->assertDatabaseHas('review_comments', ['id' => $comment->id]);
    }

    public function test_protecao_administrativa_validacao_e_filtros_de_auditoria(): void
    {
        [$admin, $owner, $viewer] = $this->users();
        $url = "/api/v1/moderation/users/{$owner->id}/suspension";
        $this->patchJson($url, ['suspended' => true, 'reason' => 'Test'])->assertUnauthorized();
        $this->actingAs($viewer, 'sanctum')->patchJson($url, ['suspended' => true, 'reason' => 'Test'])->assertForbidden();
        $this->getJson('/api/v1/moderation/events')->assertForbidden();
        $admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['suspended' => true, 'reason' => 'Test'])->assertForbidden();
        $admin->markEmailAsVerified();
        $this->patchJson($url, ['suspended' => true, 'reason' => '   '])->assertUnprocessable();
        $this->patchJson($url, ['suspended' => true, 'reason' => str_repeat('x', 1001)])->assertUnprocessable();
        $this->patchJson("/api/v1/moderation/users/{$admin->id}/suspension", ['suspended' => true, 'reason' => 'Self'])->assertForbidden();
        $viewer->assignRole('admin');
        $this->patchJson("/api/v1/moderation/users/{$viewer->id}/suspension", ['suspended' => true, 'reason' => 'Admin'])->assertForbidden();
        $this->patchJson($url, ['suspended' => true, 'reason' => 'Spam'])->assertOk();
        $this->getJson("/api/v1/moderation/events?user_id={$owner->id}&action=user_suspended")->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/moderation/events?action=unknown')->assertUnprocessable();
    }

    public function test_decisoes_sobre_denuncias_sao_auditadas_idempotentes_e_preservadas(): void
    {
        [$admin, $owner, $viewer] = $this->users();
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $review = $list->reviews()->create(['review' => 'Content', 'is_public' => true]);
        $id = $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review->id}/reports", ['reason' => 'Report'])->assertCreated()->json('data.id');
        $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/moderation/reports/{$id}", ['status' => 'resolved', 'action' => 'hide'])->assertUnprocessable();
        $decision = ['status' => 'resolved', 'action' => 'hide', 'reason' => 'Harassment'];
        $this->patchJson("/api/v1/moderation/reports/{$id}", $decision)->assertOk();
        $this->patchJson("/api/v1/moderation/reports/{$id}", $decision)->assertOk();
        $this->assertDatabaseCount('moderation_events', 2);
        DB::table('content_reports')->where('id', $id)->delete();
        DB::table('users')->where('id', $owner->id)->delete();
        $this->getJson("/api/v1/moderation/events?report_id={$id}&user_id={$owner->id}")->assertOk()->assertJsonPath('total', 2);
        $this->assertDatabaseHas('moderation_events', ['report_id' => null, 'report_original_id' => $id, 'user_id' => null, 'user_original_id' => $owner->id]);
        DB::table('users')->where('id', $admin->id)->delete();
        $this->assertDatabaseHas('moderation_events', ['actor_id' => null, 'actor_original_id' => $admin->id]);
    }

    public function test_auditoria_rejeita_edicao_direta(): void
    {
        $event = ModerationEvent::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('moderation_events')->where('id', $event->id)->update(['reason' => 'Tampered']);
    }

    public function test_auditoria_rejeita_exclusao_direta(): void
    {
        $event = ModerationEvent::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('moderation_events')->where('id', $event->id)->delete();
    }

    public function test_reativacao_preserva_ocultacao_da_moderacao_e_restaura_videos_publicos(): void
    {
        [$admin, $owner, $viewer] = $this->users();
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $review = $list->reviews()->create(['review' => 'Moderated', 'is_public' => true]);
        $review->forceFill(['hidden_at' => now()])->save();
        $video = AnimeVideo::factory()->public()->create(['user_id' => $owner->id]);
        $url = "/api/v1/moderation/users/{$owner->id}/suspension";
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['suspended' => true, 'reason' => 'Spam'])->assertOk();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/videos/{$video->id}")->assertNotFound();
        $this->getJson('/api/v1/anime/videos')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($admin, 'sanctum')->patchJson($url, ['suspended' => false, 'reason' => 'Appeal'])->assertOk();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/videos/{$video->id}")->assertOk();
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertNotFound();
        $this->assertNotNull($review->fresh()->hidden_at);
    }

    public function test_auditoria_rejeita_remover_referencia_de_ator_existente(): void
    {
        $event = ModerationEvent::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('moderation_events')->where('id', $event->id)->update(['actor_id' => null]);
    }

    private function users(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');

        return [$admin, $owner, $viewer];
    }
}
