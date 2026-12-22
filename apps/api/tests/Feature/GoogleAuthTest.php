<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private string $front;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.google.client_id' => 'client', 'services.google.client_secret' => 'secret']);
        $this->front = rtrim(config('services.frontend_url'), '/');
    }

    private function google(string $sub = '1001', string $email = 'pessoa@gmail.com', bool $verified = true): void
    {
        Socialite::fake('google', (new GoogleUser)->setRaw(['sub' => $sub, 'email' => $email, 'email_verified' => $verified])
            ->map(['id' => $sub, 'email' => $email, 'name' => 'Pessoa Google']));
    }

    /** O caminho do site: ir ao Google e voltar. */
    private function roundTrip(string $intent = 'login'): TestResponse
    {
        $this->get('/api/v1/auth/google/redirect'.($intent === 'link' ? '?intent=link' : ''))->assertRedirect('https://socialite.fake/google/authorize');

        return $this->get('/api/v1/auth/google/callback?code=abc&state=xyz');
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create(['password' => 'password', 'password_changed_at' => now(), ...$attributes]);
        $user->assignRole('user');

        return $user;
    }

    public function test_sem_as_chaves_o_botao_some_e_o_redirect_avisa(): void
    {
        config(['services.google.client_id' => null]);
        $this->getJson('/api/v1/auth/providers')->assertOk()->assertJsonPath('data.google', false);
        $this->get('/api/v1/auth/google/redirect')->assertRedirect("{$this->front}/entrar?google=indisponivel");

        config(['services.google.client_id' => 'client']);
        $this->getJson('/api/v1/auth/providers')->assertJsonPath('data.google', true);
    }

    public function test_conta_nova_escolhe_o_nome_aceita_os_termos_e_ja_entra_confirmada(): void
    {
        $this->google();
        $this->roundTrip()->assertRedirect("{$this->front}/entrar?modo=google");
        $this->assertGuest('web');

        $this->getJson('/api/v1/auth/google/pending')->assertOk()
            ->assertJsonPath('data.email', 'pessoa@gmail.com')->assertJsonPath('data.name', 'Pessoa Google');
        $this->postJson('/api/v1/auth/google/register', ['username' => 'pessoa_g'])->assertJsonValidationErrors(['accept_terms', 'minimum_age']);
        $this->postJson('/api/v1/auth/google/register', ['username' => 'pessoa_g', 'accept_terms' => true, 'minimum_age' => true])
            ->assertCreated()
            ->assertJsonPath('user.username', 'pessoa_g')
            ->assertJsonPath('user.has_password', false)
            ->assertJsonPath('user.google_linked', true)
            ->assertJsonPath('user.terms_required', false);

        $user = User::where('email', 'pessoa@gmail.com')->firstOrFail();
        $this->assertSame('1001', $user->google_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password_changed_at);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue(AccessLog::where('user_id', $user->id)->where('event', 'registered_google')->exists());
        // O cadastro pendente acabou.
        $this->getJson('/api/v1/auth/google/pending')->assertNotFound();

        // Senha desconhecida: entrar com senha dá o erro comum.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/login', ['login' => 'pessoa@gmail.com', 'password' => 'qualquer-coisa'])->assertUnauthorized();
    }

    public function test_a_conversa_com_o_google_usa_o_certificado_do_projeto_e_tem_limite_de_tempo(): void
    {
        $client = (fn () => $this->getHttpClient())->call(Socialite::driver('google'));
        $options = (fn () => $this->config)->call($client);

        $this->assertSame(base_path('cacert.pem'), $options['verify']);
        $this->assertSame(10, $options['timeout']);
        $this->assertSame(5, $options['connect_timeout']);
    }

    public function test_cadastro_pendente_vence_depois_de_meia_hora(): void
    {
        $this->google();
        $this->roundTrip();
        $this->travel(31)->minutes();
        $this->getJson('/api/v1/auth/google/pending')->assertNotFound();
        $this->postJson('/api/v1/auth/google/register', ['username' => 'pessoa_g', 'accept_terms' => true, 'minimum_age' => true])->assertNotFound();
    }

    public function test_mesmo_email_confirmado_liga_e_entra_e_depois_vale_pelo_sub(): void
    {
        $user = $this->user(['email' => 'Pessoa@Gmail.com', 'email_verified_at' => null]);
        $this->google();
        $this->roundTrip()->assertRedirect("{$this->front}/");
        $this->assertAuthenticatedAs($user, 'web');
        $fresh = $user->fresh();
        $this->assertSame('1001', $fresh->google_id);
        $this->assertTrue($fresh->hasVerifiedEmail());
        $this->assertSame(['google_linked', 'login_google'], AccessLog::where('user_id', $user->id)->orderBy('id')->pluck('event')->all());

        // Trocar o e-mail não desliga: o Google é reconhecido pelo sub.
        $fresh->forceFill(['email' => 'outro@example.com'])->save();
        $this->post('/api/v1/logout');
        $this->app['auth']->forgetGuards();
        $this->google('1001', 'pessoa@gmail.com');
        $this->roundTrip()->assertRedirect("{$this->front}/");
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_recusa_email_nao_confirmado_conta_suspensa_e_email_ligado_a_outro_google(): void
    {
        $this->google(verified: false);
        $this->roundTrip()->assertRedirect("{$this->front}/entrar?google=nao-confirmado");

        $this->user(['email' => 'ligada@gmail.com', 'google_id' => '2002']);
        $this->google('3003', 'ligada@gmail.com');
        $this->roundTrip()->assertRedirect("{$this->front}/entrar?google=outra-conta");

        $suspended = $this->user(['google_id' => '4004', 'suspended_at' => now()]);
        $this->google('4004', $suspended->email);
        $this->roundTrip()->assertRedirect("{$this->front}/entrar?google=suspensa");
        $this->assertGuest('web');
        $this->assertTrue(AccessLog::where('user_id', $suspended->id)->where('event', 'login_failed')->exists());

        // Desistir na tela do Google.
        $this->get('/api/v1/auth/google/redirect');
        $this->get('/api/v1/auth/google/callback?error=access_denied')->assertRedirect("{$this->front}/entrar?google=cancelado");
    }

    public function test_ligar_pelas_configuracoes_e_desligar_so_com_senha_propria(): void
    {
        $user = $this->user();
        $this->get('/api/v1/auth/google/redirect?intent=link')->assertRedirect("{$this->front}/entrar?google=entre-primeiro");

        $this->actingAs($user, 'web');
        $this->google('5005', 'email-diferente@gmail.com');
        $this->roundTrip('link')->assertRedirect("{$this->front}/configuracoes/conta?google=ligado");
        $this->assertSame('5005', $user->fresh()->google_id);

        // O mesmo Google não liga em duas contas.
        $other = $this->user();
        $this->actingAs($other, 'web');
        $this->roundTrip('link')->assertRedirect("{$this->front}/configuracoes/conta?google=em-uso");

        $this->actingAs($user->fresh(), 'sanctum')->deleteJson('/api/v1/me/google')->assertOk()->assertJsonPath('data.google_linked', false);
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_conta_sem_senha_cria_uma_e_so_entao_desliga_o_google(): void
    {
        $user = $this->user(['google_id' => '6006', 'password_changed_at' => null]);
        $this->actingAs($user, 'sanctum');

        $this->deleteJson('/api/v1/me/google')->assertStatus(422);
        $this->postJson('/api/v1/me/password', ['password' => 'nova-senha-1', 'password_confirmation' => 'outra'])->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/me/password', ['password' => 'nova-senha-1', 'password_confirmation' => 'nova-senha-1'])->assertOk();
        $this->assertNotNull($user->fresh()->password_changed_at);
        $this->postJson('/api/v1/me/password', ['password' => 'outra-senha-1', 'password_confirmation' => 'outra-senha-1'])->assertStatus(422);
        $this->deleteJson('/api/v1/me/google')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/login', ['login' => $user->email, 'password' => 'nova-senha-1'])->assertOk();
    }
}
