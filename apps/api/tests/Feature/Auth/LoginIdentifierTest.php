<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Usernames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginIdentifierTest extends TestCase
{
    use RefreshDatabase;

    private function account(): User
    {
        return User::factory()->create(['email' => 'ana@example.com', 'username' => 'ana_lima', 'password' => 'password']);
    }

    /** @return array<string, array{string}> */
    public static function accepted(): array
    {
        return [
            'e-mail' => ['ana@example.com'],
            'e-mail em maiúsculas' => ['  Ana@Example.COM '],
            'nome' => ['ana_lima'],
            'nome com @' => ['@ana_lima'],
            'nome em maiúsculas' => ['ANA_Lima'],
        ];
    }

    #[DataProvider('accepted')]
    public function test_entra_com_email_ou_nome_de_usuario(string $login): void
    {
        $user = $this->account();

        $this->postJson('/api/v1/login', ['login' => $login, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_versoes_antigas_ainda_entram_pelo_campo_email(): void
    {
        $user = $this->account();

        $this->postJson('/api/v1/login', ['email' => 'ANA@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_conta_inexistente_e_senha_errada_dao_a_mesma_resposta(): void
    {
        $this->account();

        $wrongPassword = $this->postJson('/api/v1/login', ['login' => 'ana_lima', 'password' => 'errada']);
        $noAccount = $this->postJson('/api/v1/login', ['login' => 'ninguem_aqui', 'password' => 'password']);
        $noEmail = $this->postJson('/api/v1/login', ['login' => 'ninguem@example.com', 'password' => 'password']);

        $wrongPassword->assertStatus(401);
        $noAccount->assertStatus(401);
        $noEmail->assertStatus(401);
        $this->assertSame($wrongPassword->json(), $noAccount->json());
        $this->assertSame($wrongPassword->json(), $noEmail->json());
    }

    public function test_nome_antigo_nao_serve_para_entrar(): void
    {
        $user = $this->account();
        Usernames::change($user, 'ana_nova');

        $this->postJson('/api/v1/login', ['login' => 'ana_lima', 'password' => 'password'])->assertStatus(401);
        $this->postJson('/api/v1/login', ['login' => 'ana_nova', 'password' => 'password'])->assertOk();
    }

    public function test_conta_suspensa_continua_sem_acesso_pelo_nome(): void
    {
        $this->account()->forceFill(['suspended_at' => now()])->save();

        $this->postJson('/api/v1/login', ['login' => '@ana_lima', 'password' => 'password'])->assertForbidden();
    }

    public function test_exige_email_ou_nome(): void
    {
        $this->postJson('/api/v1/login', ['password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['login', 'email']);
        $this->postJson('/api/v1/login', ['login' => ['ana'], 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('login');
    }

    public function test_trocar_maiusculas_ou_por_arroba_nao_da_mais_tentativas(): void
    {
        RateLimiter::clear('auth');
        $this->account();
        $variants = ['ana_lima', 'ANA_LIMA', '@ana_lima', 'Ana_Lima', '@ANA_lima'];

        foreach ($variants as $login) {
            $this->postJson('/api/v1/login', ['login' => $login, 'password' => 'errada'])->assertStatus(401);
        }

        $this->postJson('/api/v1/login', ['login' => '@Ana_LIMA', 'password' => 'password'])->assertStatus(429);
    }
}
