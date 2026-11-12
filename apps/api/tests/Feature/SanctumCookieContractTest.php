<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanctumCookieContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_spa_login_with_csrf_and_logout_preserve_cookie_contract(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        app()->instance('env', 'local');
        try {
            $this->withSession(['_token' => 'initial-csrf'])->withHeaders(['Origin' => 'http://localhost:3000', 'X-CSRF-TOKEN' => 'initial-csrf'])
                ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password123'])->assertOk()->assertJsonMissingPath('token');
            $this->assertAuthenticatedAs($user, 'web');
            $this->assertDatabaseCount('personal_access_tokens', 0);
            $this->getJson('/api/v1/profile/me')->assertOk();
            $this->withHeader('X-CSRF-TOKEN', session()->token())->postJson('/api/v1/logout')->assertOk();
            $this->assertGuest('web');
            $this->app['auth']->forgetGuards();
            $this->getJson('/api/v1/profile/me')->assertUnauthorized();
        } finally {
            app()->instance('env', 'testing');
        }
    }
}
