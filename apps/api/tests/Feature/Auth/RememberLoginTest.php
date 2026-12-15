<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/** "Continuar conectado": com a sessão vencida, o cookie lembrado entra de novo sozinho. */
class RememberLoginTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = ['Origin' => 'http://localhost:3000'];

    public function test_remembered_login_survives_an_expired_session_for_sixty_days(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $cookie = $this->rememberCookie($this->signIn($user, true));

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addDays(60)->timestamp, $cookie->getExpiresTime(), 60);
        $this->onNewSession($cookie)->assertOk()->assertJsonPath('id', $user->id);
    }

    public function test_login_without_the_option_ends_with_the_session(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->assertNull($this->rememberCookie($this->signIn($user, false)));
        $this->onNewSession(null)->assertUnauthorized();
    }

    public function test_logout_forgets_only_the_current_device(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $phone = $this->rememberCookie($this->signIn($user, true));
        $this->forgetSession();
        $computer = $this->rememberCookie($this->signIn($user, true));

        $response = $this->withCookie($computer->getName(), $computer->getValue())
            ->withCredentials()->withHeaders(self::ORIGIN)->postJson('/api/v1/logout')->assertOk();

        $this->assertLessThan(now()->timestamp, $this->rememberCookie($response)->getExpiresTime());
        $this->onNewSession($phone)->assertOk();
    }

    public function test_logout_all_password_change_and_suspension_end_remembered_logins(): void
    {
        foreach (['logout-all', 'password', 'suspension'] as $reason) {
            $user = User::factory()->create(['password' => 'password123']);
            $cookie = $this->rememberCookie($this->signIn($user, true));
            match ($reason) {
                'logout-all' => $this->withHeaders(self::ORIGIN)->postJson('/api/v1/logout-all')->assertOk(),
                'password' => $user->fresh()->forceFill(['password' => 'another-password123'])->save(),
                'suspension' => $user->fresh()->revokeAllAccess(),
            };

            $this->onNewSession($cookie)->assertUnauthorized();
        }
    }

    private function signIn(User $user, bool $remember): TestResponse
    {
        return $this->withHeaders(self::ORIGIN)->postJson('/api/v1/login', [
            'email' => $user->email, 'password' => 'password123', 'remember' => $remember,
        ])->assertOk()->assertJsonMissingPath('token');
    }

    private function rememberCookie(TestResponse $response): ?Cookie
    {
        return $response->getCookie(Auth::guard('web')->getRecallerName());
    }

    /** A sessão venceu: só o cookie lembrado (ou nenhum) chega à API. */
    private function onNewSession(?Cookie $cookie): TestResponse
    {
        $this->forgetSession();
        if ($cookie) {
            $this->withCookie($cookie->getName(), $cookie->getValue());
        }

        return $this->withCredentials()->withHeaders(self::ORIGIN)->getJson('/api/v1/user');
    }

    private function forgetSession(): void
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->app['auth']->forgetGuards();
    }
}
