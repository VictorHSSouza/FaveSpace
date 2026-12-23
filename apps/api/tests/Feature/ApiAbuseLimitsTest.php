<?php

namespace Tests\Feature;

use App\Jobs\ImportCatalogPage;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiAbuseLimitsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sem_email_verificado_so_ficam_os_fluxos_de_acesso(): void
    {
        [$user, $other] = $this->users();
        $user->forceFill(['email_verified_at' => null])->save();
        $list = FranchiseList::factory()->public()->create(['user_id' => $other->id]);
        $this->actingAs($user, 'sanctum');
        $writes = [
            ['POST', "/api/v1/users/{$other->id}/follow", []],
            ['DELETE', "/api/v1/users/{$other->id}/follow", []],
            ['PUT', '/api/v1/profile/me', ['name' => 'New name']],
            ['POST', '/api/v1/anime/lists', ['franchise_id' => $list->franchise_id]],
            ['PATCH', "/api/v1/anime/lists/{$list->id}", ['is_public' => true]],
            ['DELETE', "/api/v1/anime/lists/{$list->id}", []],
            ['POST', '/api/v1/anime/videos', []],
            ['POST', "/api/v1/users/{$other->id}/block", []],
            ['DELETE', "/api/v1/users/{$other->id}/block", []],
            ['POST', '/api/v1/favorite-folders', ['name' => 'Later']],
            ['POST', "/api/v1/anime/lists/{$list->id}/favorite", []],
            ['POST', '/api/v1/anime/import', []],
        ];
        foreach ($writes as [$method, $url, $body]) {
            $this->json($method, $url, $body)->assertForbidden()->assertJsonPath('code', 'EMAIL_UNVERIFIED');
        }
        $this->getJson('/api/v1/profile/me')->assertForbidden()->assertJsonPath('code', 'EMAIL_UNVERIFIED');
        $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('email_verified_at', null);
        $this->postJson('/api/v1/email/verification-notification')->assertOk();
        $this->postJson('/api/v1/logout')->assertOk();
    }

    public function test_leituras_sao_limitadas_por_usuario(): void
    {
        [$user, $other] = $this->users();
        config(['api_limits.read' => 2]);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/profile/me')->assertOk();
        $this->getJson('/api/v1/profile/me')->assertOk();
        $this->getJson('/api/v1/profile/me')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/profile/me')->assertOk();
    }

    public function test_buscas_tem_limite_adicional_sem_bloquear_leituras_normais(): void
    {
        [$user] = $this->users();
        config(['api_limits.read' => 10, 'api_limits.search' => 2]);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/search?q=Missing')->assertOk();
        $this->getJson('/api/v1/character/search?q=Missing')->assertOk();
        $this->getJson('/api/v1/anime/franchises/search?q=Missing')->assertTooManyRequests();
        $this->getJson('/api/v1/profile/me')->assertOk();
    }

    public function test_escritas_sociais_e_perfil_compartilham_limite(): void
    {
        [$user, $other] = $this->users();
        config(['api_limits.social' => 2]);
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/users/{$other->id}/follow")->assertOk();
        $this->putJson('/api/v1/profile/me', ['bio' => 'Bio'])->assertOk();
        $this->deleteJson("/api/v1/users/{$other->id}/follow")->assertTooManyRequests();
        $this->assertTrue($user->following()->whereKey($other->id)->exists());
    }

    public function test_perfil_tem_limite_adicional_e_recupera_apos_janela(): void
    {
        [$user] = $this->users();
        config(['api_limits.social' => 10, 'api_limits.profile' => 2]);
        $this->freezeTime();
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/profile/me', ['bio' => 'First'])->assertOk();
        $this->putJson('/api/v1/profile/me', ['bio' => 'Second'])->assertOk();
        $this->putJson('/api/v1/profile/me', ['bio' => 'Blocked'])->assertTooManyRequests();
        $this->assertSame('Second', $user->fresh()->bio);
        $this->travel(61)->seconds();
        $this->putJson('/api/v1/profile/me', ['bio' => 'Allowed'])->assertOk();
    }

    public function test_importacao_e_moderacao_tem_limites_proprios(): void
    {
        [$user, $other] = $this->users();
        Queue::fake([ImportCatalogPage::class]);
        config(['api_limits.import' => 2, 'api_limits.moderation' => 2]);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/import')->assertAccepted();
        $this->postJson('/api/v1/anime/import')->assertAccepted();
        $this->postJson('/api/v1/anime/import')->assertTooManyRequests();
        Queue::assertPushed(ImportCatalogPage::class, 2);
        $user->assignRole('admin');
        $url = "/api/v1/moderation/users/{$other->id}/suspension";
        $this->patchJson($url, ['suspended' => true, 'reason' => 'Spam'])->assertOk();
        $this->patchJson($url, ['suspended' => false, 'reason' => 'Appeal'])->assertOk();
        $this->patchJson($url, ['suspended' => true, 'reason' => 'Blocked'])->assertTooManyRequests();
        // Abrir as telas da moderação não gasta nem sofre o limite das ações.
        $this->getJson('/api/v1/moderation/events')->assertOk();
        $this->assertNull($other->fresh()->suspended_at);
    }

    public function test_limite_vazio_ou_zero_no_ambiente_usa_o_padrao(): void
    {
        $limits = function (string $value): array {
            $_SERVER['API_READ_PER_MINUTE'] = $_ENV['API_READ_PER_MINUTE'] = $value;
            try {
                return require config_path('api_limits.php');
            } finally {
                unset($_SERVER['API_READ_PER_MINUTE'], $_ENV['API_READ_PER_MINUTE']);
            }
        };
        $this->assertSame(300, $limits('')['read']);
        $this->assertSame(300, $limits('0')['read']);
        $this->assertSame(450, $limits('450')['read']);
    }

    private function users(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('editor');
        $other = User::factory()->create();
        $other->assignRole('user');

        return [$user, $other];
    }
}
