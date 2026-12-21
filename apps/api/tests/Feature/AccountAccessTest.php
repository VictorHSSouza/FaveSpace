<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\ModerationEvent;
use App\Models\User;
use App\Models\UserReport;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role = 'user', array $attributes = []): User
    {
        $user = User::factory()->create(['password' => 'password', ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    private function login(User $user, string $password = 'password', string $ip = '200.10.20.30'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', self::CHROME)
            ->postJson('/api/v1/login', ['login' => $user->email, 'password' => $password]);
    }

    public function test_entrar_falhar_e_trocar_a_senha_ficam_no_registro_com_o_ip_de_quem_acessa(): void
    {
        $user = $this->user();

        $this->login($user, 'errada')->assertUnauthorized();
        // Atrás do Caddy, o IP vem do cabeçalho do proxy (rede privada do Docker).
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])->withHeaders(['X-Forwarded-For' => '187.1.2.3', 'User-Agent' => self::CHROME])
            ->postJson('/api/v1/login', ['login' => $user->email, 'password' => 'password'])->assertOk();
        $token = $this->login($user)->json('token');
        $this->withToken($token)->putJson('/api/v1/password', ['current_password' => 'password', 'password' => 'nova-senha-123', 'password_confirmation' => 'nova-senha-123'])->assertOk();

        $logs = AccessLog::where('user_id', $user->id)->orderBy('id')->get();
        $this->assertSame(['login_failed', 'login', 'login', 'password_changed'], $logs->pluck('event')->all());
        $this->assertSame(['200.10.20.30', '187.1.2.3'], $logs->take(2)->pluck('ip')->all());
        $this->assertSame('Chrome · Windows', $logs->first()->agent);
        $fresh = $user->fresh();
        $this->assertNotNull($fresh->last_login_at);
        $this->assertNotNull($fresh->password_changed_at);
        // Conta que não existe: registra a tentativa, sem conta.
        $this->postJson('/api/v1/login', ['login' => 'ninguem@example.com', 'password' => 'x'])->assertUnauthorized();
        $this->assertSame(1, AccessLog::whereNull('user_id')->where('event', 'login_failed')->count());
    }

    public function test_ultima_atividade_e_gravada_no_maximo_a_cada_cinco_minutos(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/user')->assertOk();
        $first = $user->fresh()->last_seen_at;
        $this->assertNotNull($first);

        $this->travel(2)->minutes();
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/user');
        $this->assertTrue($user->fresh()->last_seen_at->equalTo($first));

        $this->travel(4)->minutes();
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/user');
        $this->assertTrue($user->fresh()->last_seen_at->gt($first));
    }

    public function test_admin_busca_por_nome_e_mail_ou_ip_e_ve_a_ficha_e_o_historico(): void
    {
        $admin = $this->user('admin');
        $target = $this->user('user', ['username' => 'alvo_teste', 'email' => 'alvo@example.com']);
        $other = $this->user();
        $this->login($target, ip: '201.5.6.7');
        UserReport::create(['user_id' => $other->id, 'reported_user_id' => $target->id, 'category' => 'spam', 'reason' => 'x', 'status' => 'open', 'snapshot' => []]);
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin, 'sanctum');
        foreach (['alvo', '@Alvo_', 'ALVO@exa', '201.5.', '201.5.6.7'] as $q) {
            $this->getJson('/api/v1/moderation/accounts?q='.urlencode($q))->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $target->id);
        }
        $this->getJson('/api/v1/moderation/accounts?q=1')->assertJsonValidationErrors('q');

        $this->getJson("/api/v1/moderation/accounts/{$target->id}")->assertOk()
            ->assertJsonPath('data.email', 'alvo@example.com')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.reports.received', 1)
            ->assertJsonPath('data.reports.made', 0)
            ->assertJsonPath('data.sessions.0.kind', 'token')
            ->assertJsonPath('data.roles', ['user']);
        $this->getJson("/api/v1/moderation/accounts/{$target->id}/access-logs")->assertOk()
            ->assertJsonPath('data.0.event', 'login')->assertJsonPath('data.0.ip', '201.5.6.7')
            ->assertJsonPath('next_cursor', null);
    }

    public function test_admin_ve_quem_esta_online_agora_e_quantos_usaram_no_dia(): void
    {
        $admin = $this->user('admin');
        $recent = $this->user('user', ['last_seen_at' => now()->subMinutes(2)]);
        $this->user('user', ['last_seen_at' => now()->subMinutes(20)]);
        $this->user('user', ['last_seen_at' => now()->subDays(2)]);
        $this->user();

        // O próprio admin entra na lista ao abrir a tela.
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/moderation/accounts/online')->assertOk()
            ->assertJsonPath('counts.now', 2)
            ->assertJsonPath('counts.day', 3)
            ->assertJsonPath('minutes', 5)
            ->assertJsonPath('data.0.id', $admin->id)
            ->assertJsonPath('data.1.id', $recent->id)
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->user('moderator'), 'sanctum')->getJson('/api/v1/moderation/accounts/online')->assertForbidden();
    }

    public function test_admin_encerra_as_sessoes_com_motivo_e_fica_no_historico(): void
    {
        $admin = $this->user('admin');
        $target = $this->user();
        $target->createToken('celular');

        $this->actingAs($admin, 'sanctum');
        $this->postJson("/api/v1/moderation/accounts/{$target->id}/revoke-sessions")->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/moderation/accounts/{$admin->id}/revoke-sessions", ['reason' => 'teste'])->assertStatus(422);
        $this->postJson("/api/v1/moderation/accounts/{$target->id}/revoke-sessions", ['reason' => 'Conta invadida'])->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        $this->assertTrue(AccessLog::where('user_id', $target->id)->where('event', 'sessions_revoked')->exists());
        $this->assertTrue(ModerationEvent::where('action', 'sessions_revoked')->where('user_id', $target->id)->exists());
    }

    public function test_moderador_e_editor_nao_veem_acessos(): void
    {
        $target = $this->user();
        foreach (['moderator', 'editor', 'user'] as $role) {
            $this->actingAs($this->user($role), 'sanctum');
            $this->getJson('/api/v1/moderation/accounts?q=ab')->assertForbidden();
            $this->getJson("/api/v1/moderation/accounts/{$target->id}")->assertForbidden();
            $this->getJson("/api/v1/moderation/accounts/{$target->id}/access-logs")->assertForbidden();
            $this->postJson("/api/v1/moderation/accounts/{$target->id}/revoke-sessions", ['reason' => 'x x x'])->assertForbidden();
        }
    }

    public function test_registros_com_mais_de_seis_meses_somem_e_ficam_depois_da_conta_apagada(): void
    {
        $user = $this->user();
        AccessLog::create(['user_id' => $user->id, 'event' => 'login', 'ip' => '1.1.1.1']);
        $this->travel(6)->months();
        $this->travel(1)->days();
        AccessLog::create(['user_id' => $user->id, 'event' => 'login', 'ip' => '2.2.2.2']);
        $user->delete();

        $this->artisan('model:prune', ['--model' => [AccessLog::class]])->assertSuccessful();

        $this->assertSame(['2.2.2.2'], AccessLog::pluck('ip')->all());
    }

    public function test_navegador_resumido(): void
    {
        $this->assertSame('Safari · iOS', AccessLog::summarize('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1'));
        $this->assertSame('Edge · Windows', AccessLog::summarize('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0'));
        $this->assertSame('Chrome · Android', AccessLog::summarize('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'));
        $this->assertSame('Outro', AccessLog::summarize('okhttp/4.12'));
        $this->assertNull(AccessLog::summarize(null));
    }
}
