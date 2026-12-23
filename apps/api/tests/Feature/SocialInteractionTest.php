<?php

namespace Tests\Feature;

use App\Models\AnimeList;
use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SocialInteractionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    #[TestWith(['franchise'])]
    #[TestWith(['anime'])]
    public function test_comentarios_respostas_e_permissoes(string $kind): void
    {
        Notification::fake();
        [$list, $review, $viewer] = $this->fixture($kind);
        $base = "/api/v1/reviews/{$kind}/{$review->id}";
        $root = $this->actingAs($viewer, 'sanctum')->postJson($base.'/comments', ['body' => 'Great review', 'user_id' => $list->user_id])->assertCreated();
        $id = $root->json('data.id');
        $this->assertDatabaseHas('review_comments', ['id' => $id, 'user_id' => $viewer->id, 'body' => 'Great review']);
        $reply = $this->postJson($base.'/comments', ['body' => 'Reply', 'parent_id' => $id])->assertCreated();
        $this->postJson($base.'/comments', ['body' => 'Too deep', 'parent_id' => $reply->json('data.id')])->assertUnprocessable();
        $this->getJson($base.'/comments')->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.user.email');
        $this->actingAs($list->user, 'sanctum')->patchJson("/api/v1/comments/{$id}", ['body' => 'Stolen'])->assertForbidden();
        $this->actingAs($viewer, 'sanctum')->patchJson("/api/v1/comments/{$id}", ['body' => 'Edited', 'contains_spoilers' => true])->assertOk();
        $this->assertDatabaseHas('review_comments', ['id' => $id, 'body' => 'Edited', 'contains_spoilers' => true]);
        $this->deleteJson("/api/v1/comments/{$id}")->assertOk();
        $this->assertDatabaseCount('review_comments', 0);
        Notification::assertSentTo($list->user, ReviewActivity::class);
    }

    public function test_review_privada_nao_permite_comentar_curtir_compartilhar_ou_denunciar_por_terceiro(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $review->update(['is_public' => false]);
        $base = "/api/v1/reviews/franchise/{$review->id}";
        $this->actingAs($viewer, 'sanctum')->getJson($base.'/comments')->assertNotFound();
        foreach (['comments' => ['body' => 'No'], 'like' => [], 'share' => [], 'reports' => ['reason' => 'No']] as $action => $payload) {
            $this->postJson($base.'/'.$action, $payload)->assertNotFound();
        }
        $this->actingAs($list->user, 'sanctum')->postJson($base.'/share')->assertForbidden();
        $this->assertDatabaseCount('review_comments', 0);
        $this->assertDatabaseCount('review_interactions', 0);
    }

    public function test_resposta_precisa_ser_da_mesma_review(): void
    {
        Notification::fake();
        [$list, $review, $viewer] = $this->fixture();
        $otherReview = $list->reviews()->create(['review' => 'Other', 'is_public' => true]);
        $root = $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/reviews/franchise/{$otherReview->id}/comments", ['body' => 'Other root'])->assertCreated();
        $this->postJson("/api/v1/reviews/franchise/{$review->id}/comments", ['body' => 'Wrong parent', 'parent_id' => $root->json('data.id')])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    }

    public function test_curtida_e_compartilhamento_sao_idempotentes_e_removiveis(): void
    {
        Notification::fake();
        [$list, $review, $viewer] = $this->fixture();
        $this->actingAs($viewer, 'sanctum');
        foreach (['like', 'share'] as $kind) {
            $url = "/api/v1/reviews/franchise/{$review->id}/{$kind}";
            $this->postJson($url)->assertOk()->assertJsonPath('data.count', 1);
            $this->postJson($url)->assertOk()->assertJsonPath('data.count', 1);
            $this->deleteJson($url)->assertOk();
        }
        $this->assertDatabaseCount('review_interactions', 0);
        Notification::assertSentToTimes($list->user, ReviewActivity::class, 2);
    }

    public function test_bloqueio_remove_follows_e_impede_interacao_nos_dois_sentidos(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $viewer->following()->attach($list->user_id);
        $list->user->following()->attach($viewer->id);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/users/{$list->user_id}/block")->assertOk();
        $this->assertDatabaseCount('follows', 0);
        $this->postJson("/api/v1/reviews/franchise/{$review->id}/like")->assertNotFound();
        // Quem bloqueou vê só o cartão básico, para poder desbloquear.
        $this->getJson("/api/v1/profile/{$list->user_id}")->assertOk()->assertJsonPath('data.can_view_content', false);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertNotFound();
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($list->user, 'sanctum')->getJson("/api/v1/profile/{$viewer->id}")->assertNotFound();
        $this->actingAs($viewer, 'sanctum')->deleteJson("/api/v1/users/{$list->user_id}/block")->assertOk();
        $this->postJson("/api/v1/users/{$list->user_id}/follow")->assertOk();
    }

    public function test_denuncia_so_pode_ser_moderada_por_perfil_autorizado(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $report = $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review->id}/reports", ['reason' => 'Abusive'])->assertCreated();
        $id = $report->json('data.id');
        $this->getJson('/api/v1/moderation/reports')->assertForbidden();
        $this->patchJson("/api/v1/moderation/reports/{$id}", ['status' => 'resolved', 'action' => 'hide', 'reason' => 'Abusive content'])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/moderation/reports/{$id}", ['status' => 'resolved', 'action' => 'hide', 'reason' => 'Abusive content'])->assertOk();
        $this->assertNotNull($review->fresh()->hidden_at);
        $this->assertDatabaseHas('content_reports', ['id' => $id, 'moderator_id' => $admin->id, 'status' => 'resolved']);
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonCount(0, 'data.reviews');
        $this->getJson("/api/v1/reviews/franchise/{$review->id}/comments")->assertNotFound();
    }

    public function test_notificacoes_revalidam_visibilidade_e_nao_guardam_texto_privado(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $list->user_id, 'like'));
        $notification = $viewer->notifications()->first();
        $this->assertArrayNotHasKey('review', $notification->data);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/v1/notifications/{$notification->id}")->assertOk();
        $review->update(['is_public' => false]);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson("/api/v1/notifications/{$notification->id}")->assertNotFound();
        $this->actingAs($list->user, 'sanctum')->patchJson("/api/v1/notifications/{$notification->id}")->assertNotFound();
    }

    public function test_interacoes_exigem_autenticacao_email_verificado_e_validacao(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $url = "/api/v1/reviews/franchise/{$review->id}/comments";
        $this->postJson($url, ['body' => 'No'])->assertUnauthorized();
        $viewer->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($viewer, 'sanctum')->postJson($url, ['body' => 'No'])->assertForbidden();
        $viewer->markEmailAsVerified();
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_escritas_sociais_sao_limitadas_e_contadores_sao_expostos(): void
    {
        config(['api_limits.social' => 30]);
        Notification::fake();
        [$list, $review, $viewer] = $this->fixture();
        $this->actingAs($viewer, 'sanctum');
        $url = "/api/v1/reviews/franchise/{$review->id}";
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson($url.'/like')->assertOk();
        }
        $this->postJson($url.'/like')->assertTooManyRequests();
        $this->getJson($url)->assertOk()->assertJsonPath('data.likes_count', 1)->assertJsonPath('data.viewer_liked', true);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonPath('data.reviews.0.likes_count', 1);
        Notification::assertSentToTimes($list->user, ReviewActivity::class, 1);
    }

    private function fixture(string $kind = 'franchise'): array
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $target = $kind === 'franchise' ? $list : AnimeList::factory()->create(['franchise_list_id' => $list->id]);
        $review = $target->reviews()->create(['review' => 'A public review', 'is_public' => true]);

        return [$list, $review, $viewer];
    }
}
