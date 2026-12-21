<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_usuario_pode_se_cadastrar(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Test User',
            'username' => 'test_user',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'accept_terms' => true,
            'minimum_age' => true,
        ]);

        $response->assertStatus(201);

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
        ]);

        $user = User::where('email', 'test@example.com')->first();
        $this->assertTrue($user->hasRole('user'));
        $this->assertTrue($user->can('anime.view'));
    }

    public function test_usuario_registrado_acessa_a_busca_depois_de_confirmar_o_email(): void
    {
        $register = $this->postJson('/api/v1/register', [
            'name' => 'Test User',
            'username' => 'searcher',
            'email' => 'searcher@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'accept_terms' => true,
            'minimum_age' => true,
        ]);

        $register->assertStatus(201);
        $token = $register->json('token');

        $this->withToken($token)->getJson('/api/v1/anime/search?q=Anything')
            ->assertForbidden()->assertJsonPath('code', 'EMAIL_UNVERIFIED');

        User::where('email', 'searcher@example.com')->firstOrFail()->markEmailAsVerified();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/anime/search?q=Anything')->assertOk();
    }

    public function test_usuario_sem_role_nao_pode_acessar_rotas_com_permissao(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/search?q=One%20Piece');

        $response->assertStatus(403);
    }

    public function test_usuario_pode_fazer_login(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'password',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'test@example.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200);
    }

    public function test_usuario_pode_fazer_logout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/v1/logout');

        $response->assertStatus(200);
    }

    public function test_usuario_nao_pode_fazer_login_com_credenciais_invalidas(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'password',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'testerror@example.com',
            'password' => 'password',
        ]);

        $response->assertStatus(401);
    }

    public function test_sessao_informa_so_as_permissoes_de_administracao(): void
    {
        $user = User::factory()->create(['password' => 'password']);
        $user->assignRole('user');
        $login = fn () => $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        $response = $login()->assertJsonPath('user.permissions', []);
        $this->withToken($response->json('token'))->getJson('/api/v1/user')->assertOk()
            ->assertJsonPath('permissions', [])
            ->assertJsonMissingPath('roles')->assertJsonMissingPath('password');

        $user->syncRoles('admin');
        $login()->assertJsonPath('user.permissions', [
            'accounts.access', 'challenges.manage', 'character.nicknames.manage', 'character.quotes.manage', 'descriptions.manage', 'roles.manage', 'users.manage',
        ]);

        $user->syncRoles(['user', 'moderator']);
        $login()->assertJsonPath('user.permissions', ['challenges.manage', 'users.manage']);
    }
}
