<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChanged;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create(['email' => 'antigo@example.com', 'password' => 'password', ...$attributes]);
        $user->assignRole('user');

        return $user;
    }

    /** Link enviado ao endereço novo. */
    private function link(string $email): string
    {
        $url = null;
        Notification::assertSentTo(new AnonymousNotifiable, ConfirmNewEmail::class, function (ConfirmNewEmail $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
            $url = $notification->url;

            return $notifiable->routes['mail'] === $email;
        });

        return $url;
    }

    public function test_sem_email_confirmado_so_a_tela_de_confirmacao_responde(): void
    {
        $user = $this->user(['email_verified_at' => null]);
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('email_verified_at', null)->assertJsonPath('pending_email', null);
        $this->getJson('/api/v1/profile/me')->assertForbidden()->assertJsonPath('code', 'EMAIL_UNVERIFIED');
        $this->getJson('/api/v1/me/onboarding/picks')->assertForbidden();
        $this->postJson('/api/v1/email/verification-notification')->assertOk();
        $this->putJson('/api/v1/me/email', ['email' => 'novo@example.com', 'current_password' => 'password'])->assertOk();
        $this->postJson('/api/v1/me/deletion', ['current_password' => 'errada', 'confirmation' => 'excluir'])->assertUnprocessable();
        $this->postJson('/api/v1/logout')->assertOk();
    }

    public function test_troca_vale_so_depois_do_link_e_avisa_o_endereco_antigo(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum');

        $this->putJson('/api/v1/me/email', ['email' => ' Novo@Example.com ', 'current_password' => 'password'])
            ->assertOk()->assertJsonPath('data.pending_email', 'novo@example.com');
        $this->assertSame('antigo@example.com', $user->fresh()->email);
        $this->getJson('/api/v1/user')->assertJsonPath('pending_email', 'novo@example.com')->assertJsonPath('email', 'antigo@example.com');

        $this->get($this->link('novo@example.com'), ['Accept' => 'text/html'])
            ->assertRedirect(rtrim(config('services.frontend_url'), '/').'/email-confirmado?status=trocado');
        $fresh = $user->fresh();
        $this->assertSame('novo@example.com', $fresh->email);
        $this->assertNull($fresh->pending_email);
        $this->assertNotNull($fresh->email_verified_at);
        Notification::assertSentTo(new AnonymousNotifiable, EmailChanged::class, fn ($notification, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'antigo@example.com');
    }

    public function test_quem_nao_confirmou_o_primeiro_endereco_confirma_pelo_novo(): void
    {
        $user = $this->user(['email_verified_at' => null]);
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/email', ['email' => 'certo@example.com', 'current_password' => 'password'])->assertOk();

        $this->getJson($this->link('certo@example.com'))->assertOk();

        $this->assertSame('certo@example.com', $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/profile/me')->assertOk();
    }

    public function test_recusa_senha_errada_o_mesmo_endereco_e_endereco_de_outra_conta(): void
    {
        $user = $this->user();
        User::factory()->create(['email' => 'ocupado@example.com']);
        $this->actingAs($user, 'sanctum');

        $this->putJson('/api/v1/me/email', ['email' => 'novo@example.com', 'current_password' => 'errada'])->assertJsonValidationErrors('current_password');
        $this->putJson('/api/v1/me/email', ['email' => 'ANTIGO@example.com', 'current_password' => 'password'])->assertJsonValidationErrors('email');
        $this->putJson('/api/v1/me/email', ['email' => 'Ocupado@example.com', 'current_password' => 'password'])->assertJsonValidationErrors('email');
        Notification::assertNothingSent();
    }

    public function test_link_antigo_vencido_cancelado_ou_de_endereco_ocupado_nao_troca(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/email', ['email' => 'primeiro@example.com', 'current_password' => 'password']);
        $first = $this->link('primeiro@example.com');
        $this->putJson('/api/v1/me/email', ['email' => 'segundo@example.com', 'current_password' => 'password']);
        $second = $this->link('segundo@example.com');
        $html = ['Accept' => 'text/html'];
        $expired = rtrim(config('services.frontend_url'), '/').'/email-confirmado?status=expirado';

        // Pedir outro endereço invalida o link do primeiro.
        $this->get($first, $html)->assertRedirect($expired);
        $this->travel(61)->minutes();
        $this->get($second, $html)->assertRedirect($expired);
        $this->travelBack();

        $this->putJson('/api/v1/me/email', ['email' => 'terceiro@example.com', 'current_password' => 'password']);
        $third = $this->link('terceiro@example.com');
        User::factory()->create(['email' => 'terceiro@example.com']);
        $this->get($third, $html)->assertRedirect(rtrim(config('services.frontend_url'), '/').'/email-confirmado?status=em-uso');
        $this->assertSame('antigo@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->pending_email);

        $this->putJson('/api/v1/me/email', ['email' => 'quarto@example.com', 'current_password' => 'password']);
        $fourth = $this->link('quarto@example.com');
        $this->deleteJson('/api/v1/me/email')->assertOk()->assertJsonPath('data.pending_email', null);
        $this->get($fourth, $html)->assertRedirect($expired);
        $this->assertSame('antigo@example.com', $user->fresh()->email);
    }
}
