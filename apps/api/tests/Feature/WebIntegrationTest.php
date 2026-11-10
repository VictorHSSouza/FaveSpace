<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WebIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    public function test_status_e_reviews_exigem_autenticacao_e_permissao(): void
    {
        $anime = Anime::factory()->create(['is_adult' => false]);
        $paths = ['/api/v1/anime/list-statuses', "/api/v1/anime/franchises/{$anime->franchise_id}/reviews"];
        foreach ($paths as $path) {
            $this->getJson($path)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->create(), 'sanctum');
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_status_retorna_ids_do_banco_sem_depender_da_ordem_do_seeder(): void
    {
        AnimeListStatus::query()->forceCreate(['id' => 73, 'status' => 'Watching']);
        $this->actingAs($this->user(), 'sanctum')->getJson('/api/v1/anime/list-statuses')
            ->assertOk()->assertExactJson(['data' => [['id' => 73, 'status' => 'Watching']]]);
    }

    public function test_descoberta_pagina_reviews_publicas_e_omite_dados_privados_do_autor(): void
    {
        $list = FranchiseList::factory()->create(['is_public' => true]);
        $first = null;
        for ($i = 0; $i < 26; $i++) {
            $first = $list->reviews()->create(['review' => 'Public review '.$i, 'is_public' => true]);
        }
        $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/anime/franchises/{$list->franchise_id}/reviews")
            ->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26)
            ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('data.0.kind', 'franchise')
            ->assertJsonPath('data.0.user.id', $list->user_id)->assertJsonMissingPath('data.0.user.email');
    }

    public function test_descoberta_nao_inclui_reviews_privadas_ocultadas_bloqueadas_ou_de_conta_suspensa(): void
    {
        $viewer = $this->user();
        $visible = FranchiseList::factory()->create(['is_public' => true]);
        $public = $visible->reviews()->create(['review' => 'Visible', 'is_public' => true]);
        $visible->reviews()->create(['review' => 'Private review', 'is_public' => false]);
        $hidden = $visible->reviews()->create(['review' => 'Hidden review', 'is_public' => true]);
        $hidden->forceFill(['hidden_at' => now()])->save();
        $private = FranchiseList::factory()->create(['franchise_id' => $visible->franchise_id, 'is_public' => false]);
        $private->reviews()->create(['review' => 'Private list', 'is_public' => true]);
        $blocked = FranchiseList::factory()->create(['franchise_id' => $visible->franchise_id, 'is_public' => true]);
        $blocked->reviews()->create(['review' => 'Blocked', 'is_public' => true]);
        UserBlock::create(['blocker_id' => $blocked->user_id, 'blocked_id' => $viewer->id]);
        $suspended = FranchiseList::factory()->create(['franchise_id' => $visible->franchise_id, 'is_public' => true]);
        $suspended->reviews()->create(['review' => 'Suspended', 'is_public' => true]);
        $suspended->user->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/franchises/{$visible->franchise_id}/reviews")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $public->id);
    }

    public function test_descoberta_rejeita_franquia_adulta_ou_de_outro_provider_com_404(): void
    {
        $adult = Anime::factory()->create(['is_adult' => true]);
        $other = Anime::factory()->create(['source' => 'anilist', 'is_adult' => false]);
        $this->actingAs($this->user(), 'sanctum');
        $this->getJson("/api/v1/anime/franchises/{$adult->franchise_id}/reviews")->assertNotFound();
        $this->getJson("/api/v1/anime/franchises/{$other->franchise_id}/reviews")->assertNotFound();
    }

    public function test_filtro_de_franquia_retorna_somente_listas_do_usuario(): void
    {
        $viewer = $this->user();
        $mine = FranchiseList::factory()->create(['user_id' => $viewer->id]);
        FranchiseList::factory()->create(['user_id' => $viewer->id]);
        FranchiseList::factory()->create(['franchise_id' => $mine->franchise_id]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/lists?franchise_id='.$mine->franchise_id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/v1/anime/lists?franchise_id=invalid')->assertUnprocessable()->assertJsonValidationErrors('franchise_id');
    }

    public function test_feed_identifica_a_review_exibida_sem_expor_review_oculta(): void
    {
        $viewer = $this->user();
        $list = FranchiseList::factory()->create(['is_public' => true]);
        $viewer->following()->attach($list->user_id);
        $review = $list->reviews()->create(['review' => 'Public', 'is_public' => true]);
        $list->reviews()->create(['review' => 'Private', 'is_public' => false]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed')->assertOk()
            ->assertJsonPath('data.0.review_id', $review->id)->assertJsonPath('data.0.review_kind', 'franchise')
            ->assertJsonPath('data.0.review', 'Public');
    }

    public function test_perfil_informa_follow_e_sessao_expoe_apenas_permissoes_do_proprio_usuario(): void
    {
        $viewer = $this->user();
        $target = $this->user();
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/profile/'.$target->id)
            ->assertOk()->assertJsonPath('data.viewer_follows', false)->assertJsonMissingPath('data.email');
        $viewer->following()->attach($target->id);
        $this->getJson('/api/v1/profile/'.$target->id)->assertOk()->assertJsonPath('data.viewer_follows', true);
        $response = $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('email', $viewer->email)
            ->assertJsonMissingPath('data')->assertJsonMissingPath('password')->assertJsonMissingPath('roles');
        $this->assertContains('anime.view', $response->json('permissions'));
    }

    public function test_verificacao_pelo_navegador_redireciona_apenas_apos_assinatura_valida(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url.'&tampered=1')->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->get($url)->assertRedirect(config('services.frontend_url').'/verificar-email?verified=1');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_comentario_salvo_informa_a_review_para_reabrir_a_conversa(): void
    {
        $viewer = $this->user();
        $list = FranchiseList::factory()->create(['is_public' => true]);
        $review = $list->reviews()->create(['review' => 'Public review', 'is_public' => true]);
        $comment = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Saved comment']);
        $this->actingAs($viewer, 'sanctum')->postJson('/api/v1/comments/'.$comment->id.'/favorite')->assertOk();
        $this->getJson('/api/v1/me/favorites/texts?type=comment')->assertOk()
            ->assertJsonPath('data.0.target.id', $comment->id)
            ->assertJsonPath('data.0.target.review_id', $review->id)
            ->assertJsonPath('data.0.target.review_kind', 'franchise');
    }

    public function test_lista_de_bloqueios_identifica_a_conta_sem_expor_email(): void
    {
        $viewer = $this->user();
        $target = $this->user();
        UserBlock::create(['blocker_id' => $viewer->id, 'blocked_id' => $target->id]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/blocks')->assertOk()
            ->assertJsonPath('data.0.blocked_user.name', $target->name)
            ->assertJsonMissingPath('data.0.blocked_user.email');
    }
}
