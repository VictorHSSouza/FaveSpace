<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\TierService;
use App\Services\Usernames;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', Usernames::rule()],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            // Termos de uso, Política de privacidade e idade mínima (config/legal.php).
            'accept_terms' => ['required', 'accepted'],
            'minimum_age' => ['required', 'accepted'],
            'device_name' => ['sometimes', 'string', 'max:100'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $username = Usernames::normalize($data['username']);

        return Usernames::guard($username, null, fn () => DB::transaction(function () use ($request, $data, $username): JsonResponse {
            $user = User::create([...collect($data)->only(['name', 'email', 'password'])->all(), 'username' => $username]);
            $user->forceFill(['password_changed_at' => now()])->save();
            $user->assignRole('user');
            $user->acceptTerms();
            foreach (['franchise', 'anime', 'character'] as $category) {
                TierService::ensure($user->id, $category);
            }
            event(new Registered($user));

            return $this->authenticatedResponse($request, $user->refresh(), 201, event: 'registered');
        }));
    }

    /** Hash de uma senha descartada, só para igualar o tempo da resposta quando a conta não existe. */
    private const NO_ACCOUNT_HASH = '$2y$12$l/0OPun5OW1lTfu5RLHEFOSOTTtGp0BFrjAH8TFdl.Ouii2u7pNE6';

    public function login(Request $request): JsonResponse
    {
        // `login` aceita e-mail ou nome de usuário; `email` fica para as versões antigas do site.
        $data = $request->validate([
            'login' => ['required_without:email', 'string', 'max:255'],
            'email' => ['required_without:login', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $user = User::findForLogin($data['login'] ?? $data['email']);
        // Sem conta, compara com um hash qualquer: a resposta demora o mesmo e não revela quem existe.
        $valid = Hash::check($data['password'], $user?->password ?? self::NO_ACCOUNT_HASH);
        if (! $user || ! $valid) {
            AccessLog::record($request, $user, 'login_failed');

            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        // Entrar dentro do prazo de exclusão cancela o pedido.
        $cancelled = $user->isPendingDeletion();
        if ($cancelled) {
            $user->cancelDeletion();
        }
        if ($user->suspended_at !== null) {
            AccessLog::record($request, $user, 'login_failed');
            abort(403, 'Account suspended.');
        }

        return $this->authenticatedResponse($request, $user, extra: $cancelled ? ['deletion_cancelled' => true] : []);
    }

    public function logout(Request $request): JsonResponse
    {
        // O aparelho que sai deixa de receber notificações desta conta.
        $data = $request->validate(['push_endpoint' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        if (! empty($data['push_endpoint'])) {
            $request->user()->pushSubscriptions()->where('endpoint_hash', PushSubscription::hash($data['push_endpoint']))->delete();
        }
        AccessLog::record($request, $request->user(), 'logout');
        if ($request->hasSession()) {
            // `logout()` renovaria o remember_token e desconectaria os outros aparelhos lembrados.
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            $request->user()->currentAccessToken()?->delete();
        }

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->revokeAllAccess();
        AccessLog::record($request, $request->user(), 'logout_all');
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'All access revoked.']);
    }

    private function authenticatedResponse(Request $request, User $user, int $status = 200, array $extra = [], string $event = 'login'): JsonResponse
    {
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AccessLog::record($request, $user, $event);
        $payload = ['message' => 'Authenticated successfully.', 'user' => $user->sessionData(), ...$extra];
        if ($request->hasSession()) {
            Auth::guard('web')->login($user, $request->boolean('remember'));
            $request->session()->regenerate();
        } else {
            $expiresAt = now()->addMinutes((int) config('sanctum.expiration', 43200));
            $payload['token'] = $user->createToken($request->input('device_name', 'auth_token'), ['*'], $expiresAt)->plainTextToken;
            $payload['expires_at'] = $expiresAt->toIso8601String();
        }

        return response()->json($payload, $status);
    }
}
