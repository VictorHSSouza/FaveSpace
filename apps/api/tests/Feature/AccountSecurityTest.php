<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyAccountEmail;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_envia_verificacao_e_token_tem_validade(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $this->freezeTime();

        $response = $this->postJson('/api/v1/register', [
            'name' => 'New user', 'username' => 'new_user', 'email' => 'new@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123', 'accept_terms' => true, 'minimum_age' => true,
        ])->assertCreated()->assertJsonPath('user.onboarded_at', null);
        $this->assertArrayHasKey('onboarded_at', $response->json('user'));
        $token = PersonalAccessToken::findToken($response->json('token'));
        $this->assertSame(now()->addMinutes(config('sanctum.expiration'))->timestamp, $token->expires_at->timestamp);
        Notification::assertSentTo($token->tokenable, VerifyAccountEmail::class);
    }

    public function test_cadastro_reverte_usuario_se_role_nao_existe(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'New user', 'username' => 'rollback_user', 'email' => 'rollback@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123', 'accept_terms' => true, 'minimum_age' => true,
        ])->assertServerError();
        $this->assertDatabaseMissing('users', ['email' => 'rollback@example.com']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_da_spa_cria_sessao_sem_emitir_token(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertOk()->assertJsonMissingPath('token');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/v1/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_limite_de_login_vale_por_visitante_atras_do_proxy(): void
    {
        $viaProxy = fn (string $client) => $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeader('X-Forwarded-For', $client);

        foreach (range(1, 10) as $attempt) {
            $viaProxy('203.0.113.7')->postJson('/api/v1/login', ['email' => "a{$attempt}@example.test", 'password' => 'x'])
                ->assertUnauthorized();
        }
        $viaProxy('203.0.113.7')->postJson('/api/v1/login', ['email' => 'b@example.test', 'password' => 'x'])->assertTooManyRequests();
        $viaProxy('198.51.100.4')->postJson('/api/v1/login', ['email' => 'b@example.test', 'password' => 'x'])->assertUnauthorized();

        // Fora das redes privadas, o cabeçalho não vale: quem forja continua com o próprio IP.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->withHeader('X-Forwarded-For', '192.0.2.1')
            ->postJson('/api/v1/login', ['email' => 'c@example.test', 'password' => 'x'])->assertTooManyRequests();
    }

    public function test_spa_exige_csrf_em_requisicao_de_escrita(): void
    {
        app()->instance('env', 'local');
        try {
            $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/login', [
                'email' => 'missing@example.com', 'password' => 'password123',
            ])->assertStatus(419);
        } finally {
            app()->instance('env', 'testing');
        }
    }

    public function test_token_expirado_nao_acessa_api(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('expired', ['*'], now()->subMinute())->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_logout_global_revoga_todos_tokens_e_sessoes(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('one')->plainTextToken;
        $user->createToken('two');
        $this->withToken($token)->postJson('/api/v1/logout-all')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_recuperacao_nao_enumera_contas_e_envia_link_correto(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $known = $this->postJson('/api/v1/password/forgot', ['email' => $user->email])->assertOk();
        $unknown = $this->postJson('/api/v1/password/forgot', ['email' => 'missing@example.com'])->assertOk();
        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($user, ResetAccountPassword::class, function ($notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return str_starts_with($mail->actionUrl, config('services.frontend_url').'/reset-password?')
                && str_contains($mail->actionUrl, 'token=');
        });
    }

    public function test_reset_de_senha_revoga_acessos_e_token_nao_pode_ser_reutilizado(): void
    {
        $user = User::factory()->create();
        $user->createToken('old');
        $token = Password::createToken($user);
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'newpassword123', 'password_confirmation' => 'newpassword123'];
        $this->postJson('/api/v1/password/reset', $payload)->assertOk();
        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/v1/password/reset', $payload)->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_reset_rejeita_token_expirado(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email, 'token' => $token,
            'password' => 'newpassword123', 'password_confirmation' => 'newpassword123',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_alterar_senha_exige_senha_atual_e_revoga_acessos(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/password', [
            'current_password' => 'wrong', 'password' => 'newpassword123', 'password_confirmation' => 'newpassword123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $user->createToken('old');
        $this->putJson('/api/v1/password', [
            'current_password' => 'password123', 'password' => 'newpassword123', 'password_confirmation' => 'newpassword123',
        ])->assertOk();
        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_verificacao_exige_assinatura_valida_e_hash_do_email(): void
    {
        $user = User::factory()->unverified()->create();
        $params = ['id' => $user->id, 'hash' => sha1($user->email)];
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), $params);
        $this->getJson($url.'&extra=changed')->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => 'wrong']);
        $this->getJson($wrongHash)->assertForbidden();
        $this->getJson($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_verificacao_expirada_e_reenvio_limitado(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->getJson($url)->assertForbidden();
        $this->actingAs($user, 'sanctum');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/email/verification-notification')->assertOk();
        }
        $this->postJson('/api/v1/email/verification-notification')->assertTooManyRequests();
        Notification::assertSentToTimes($user, VerifyAccountEmail::class, 5);
    }

    public function test_emails_carry_the_brand_from_the_website(): void
    {
        config(['services.frontend_url' => 'https://fave.test/']);
        $html = (string) (new MailMessage)->line('Oi')->render();

        $this->assertStringContainsString('src="https://fave.test/icons/icon-192.png"', $html);
        $this->assertStringContainsString('href="https://fave.test"', $html);
    }

    public function test_verification_link_opened_in_a_browser_lands_on_the_website(): void
    {
        config(['services.frontend_url' => 'https://fave.test/']);
        $user = User::factory()->unverified()->create();
        $params = ['id' => $user->id, 'hash' => sha1($user->email)];
        $browser = ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8'];
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), $params);
        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => 'wrong']);

        foreach ([$expired, $wrongHash] as $url) {
            $this->get($url, $browser)->assertRedirect('https://fave.test/email-confirmado?status=expirado');
        }
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $valid = URL::temporarySignedRoute('verification.verify', now()->addHour(), $params);
        $this->get($valid, $browser)->assertRedirect('https://fave.test/email-confirmado?status=ok');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        // Abrir o mesmo link de novo continua dando certo.
        $this->get($valid, $browser)->assertRedirect('https://fave.test/email-confirmado?status=ok');
    }

    public function test_account_emails_are_written_in_portuguese(): void
    {
        config(['mail.default' => 'array', 'app.name' => 'FaveSpace']);
        $user = User::factory()->unverified()->create();
        $user->notify(new VerifyAccountEmail);
        $user->notify(new ResetAccountPassword('token'));

        $messages = app('mailer')->getSymfonyTransport()->messages()->map->getOriginalMessage();
        $this->assertSame(
            ['Confirme seu e-mail no FaveSpace', 'Crie uma nova senha no FaveSpace'],
            $messages->map->getSubject()->all(),
        );
        foreach ($messages as $message) {
            $text = $message->getHtmlBody().$message->getTextBody();
            $this->assertStringContainsString('Olá!', $text);
            $this->assertStringContainsString('não funcionar, copie e cole', $text);
            $this->assertDoesNotMatchRegularExpression('/Hello|Regards|trouble clicking|All rights|You are receiving|Please click|no further/', $text);
        }
        // A API continua respondendo em inglês; a interface traduz.
        $this->assertSame('en', app()->getLocale());
    }
}
