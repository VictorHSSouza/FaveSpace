<?php

namespace Tests\Feature;

use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationVisibilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_paginacao_e_total_excluem_notificacoes_inacessiveis_sem_consultas_por_item(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        foreach (range(1, 28) as $number) {
            $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $list->user_id, 'like'));
        }
        $hiddenReview = $list->reviews()->create(['review' => 'Hidden', 'is_public' => true]);
        $viewer->notifyNow(new ReviewActivity('franchise', $hiddenReview->id, $list->user_id, 'like'));
        $hiddenReview->forceFill(['hidden_at' => now()])->save();
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/notifications')->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('total', 28);
        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->getJson('/api/v1/notifications?page=2')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('total', 28);
        $list->update(['is_public' => false]);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_raiz_oculta_restringe_notificacao_entrega_leitura_e_contador(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $root = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Root']);
        $reply = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => $root->id]);
        $activity = new ReviewActivity('franchise', $review->id, $list->user_id, 'comment', $reply->id);
        $viewer->notifyNow($activity);
        $id = $viewer->notifications()->first()->id;
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/reviews/franchise/{$review->id}")->assertOk()->assertJsonPath('data.comments_count', 2);
        $root->forceFill(['hidden_at' => now()])->save();
        $this->assertFalse($activity->shouldSend($viewer, 'database'));
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 0);
        $this->patchJson("/api/v1/notifications/{$id}")->assertNotFound();
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertOk()->assertJsonPath('data.comments_count', 0);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonPath('data.reviews.0.comments_count', 0);
        $this->getJson("/api/v1/anime/lists/{$list->id}/history/reviews")->assertOk()->assertJsonPath('data.0.comments_count', 0);
    }

    public function test_bloqueio_do_autor_da_raiz_afeta_contadores_e_notificacoes(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $author = User::factory()->create();
        $root = $review->comments()->create(['user_id' => $author->id, 'body' => 'Root']);
        $reply = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => $root->id]);
        $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $list->user_id, 'comment', $reply->id));
        DB::table('user_blocks')->insert(['blocker_id' => $author->id, 'blocked_id' => $viewer->id]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertOk()->assertJsonPath('data.comments_count', 0);
    }

    public function test_exclusao_direta_anula_referencia_sem_apagar_json_historico(): void
    {
        [$list, $review, $viewer] = $this->fixture();
        $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $list->user_id, 'like'));
        $id = $viewer->notifications()->first()->id;
        DB::table('franchise_list_reviews')->where('id', $review->id)->delete();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'franchise_list_review_id' => null]);
        $this->assertSame($review->id, $viewer->notifications()->find($id)->data['review_id']);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 0);
    }

    private function fixture(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);

        return [$list, $list->reviews()->create(['review' => 'Public', 'is_public' => true]), $viewer];
    }
}
