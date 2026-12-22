<?php

namespace App\Http\Controllers;

use App\Models\AccessLog;
use App\Models\User;
use App\Services\TierService;
use App\Services\Usernames;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Entrar e criar conta com o Google. Fica nas rotas web (com sessão): o Google volta para o
 * callback sem os cabeçalhos que o Sanctum usa para reconhecer o site, e o `state` do OAuth
 * precisa da sessão. O resto do site lê a mesma sessão pelo cookie.
 *
 * A conta é ligada pelo `sub` do Google, não pelo e-mail: trocar de e-mail não desliga.
 */
class GoogleAuthController extends Controller
{
    /** Quanto tempo a escolha do nome de usuário espera, depois de voltar do Google. */
    private const SIGNUP_MINUTES = 30;

    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function providers(): JsonResponse
    {
        return response()->json(['data' => ['google' => self::enabled()]]);
    }

    /** `?intent=link` liga o Google à conta aberta; sem ele, entra ou cria a conta. */
    public function redirect(Request $request): RedirectResponse
    {
        $link = $request->query('intent') === 'link';
        if (! self::enabled()) {
            return $this->page($link, 'indisponivel');
        }
        if ($link && ! Auth::guard('web')->check()) {
            return $this->page(false, 'entre-primeiro');
        }
        $request->session()->put('google.intent', $link ? 'link' : 'login');

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $link = $request->session()->pull('google.intent') === 'link';
        if ($request->has('error')) {
            return $this->page($link, 'cancelado');
        }
        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            report($exception);

            return $this->page($link, 'erro');
        }
        $sub = (string) $google->getId();
        $email = mb_strtolower(trim((string) $google->getEmail()));
        $verified = filter_var($google->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOL);

        return $link ? $this->link($request, $sub) : $this->login($request, $sub, $email, $verified, (string) $google->getName());
    }

    /** O que a tela de criar conta mostra depois de voltar do Google. */
    public function pending(Request $request): JsonResponse
    {
        $signup = $this->signup($request);
        abort_unless($signup, 404, 'No pending Google sign-up.');

        return response()->json(['data' => ['name' => $signup['name'], 'email' => $signup['email']]]);
    }

    /** Conta nova pelo Google: nome de usuário, termos e idade, como no cadastro comum. */
    public function register(Request $request): JsonResponse
    {
        $signup = $this->signup($request);
        abort_unless($signup, 404, 'No pending Google sign-up.');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'username' => ['required', 'string', Usernames::rule()],
            'accept_terms' => ['required', 'accepted'],
            'minimum_age' => ['required', 'accepted'],
        ]);
        if (User::whereRaw('lower(email) = ?', [$signup['email']])->exists() || User::where('google_id', $signup['sub'])->exists()) {
            $request->session()->forget('google.signup');
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }
        $username = Usernames::normalize($data['username']);

        return Usernames::guard($username, null, fn () => DB::transaction(function () use ($request, $data, $signup, $username): JsonResponse {
            $user = User::create([
                'name' => trim($data['name'] ?? '') ?: ($signup['name'] ?: Str::before($signup['email'], '@')),
                'email' => $signup['email'],
                // Ninguém conhece esta senha: entrar com senha só depois de criar uma.
                'password' => Str::password(40),
                'username' => $username,
            ]);
            $user->forceFill(['google_id' => $signup['sub'], 'email_verified_at' => now()])->save();
            $user->assignRole('user');
            $user->acceptTerms();
            foreach (['franchise', 'anime', 'character'] as $category) {
                TierService::ensure($user->id, $category);
            }
            event(new Registered($user));
            $request->session()->forget('google.signup');
            $this->signIn($request, $user, 'registered_google');

            return response()->json(['message' => 'Authenticated successfully.', 'user' => $user->refresh()->sessionData()], 201);
        }));
    }

    private function login(Request $request, string $sub, string $email, bool $verified, string $name): RedirectResponse
    {
        $user = User::where('google_id', $sub)->first();
        if (! $user) {
            // Sem o e-mail confirmado pelo Google, não liga nem cria conta.
            if (! $verified || $email === '') {
                return $this->page(false, 'nao-confirmado');
            }
            $user = User::whereRaw('lower(email) = ?', [$email])->first();
            if ($user && $user->google_id !== null) {
                return $this->page(false, 'outra-conta');
            }
            if (! $user) {
                $request->session()->put('google.signup', ['sub' => $sub, 'email' => $email, 'name' => trim($name), 'at' => now()->timestamp]);

                return redirect()->away($this->frontend('/entrar?modo=google'));
            }
            $user->forceFill(['google_id' => $sub])->save();
            AccessLog::record($request, $user, 'google_linked');
        }
        // Como no login com senha: voltar dentro do prazo cancela a exclusão; suspensa não entra.
        if ($user->isPendingDeletion()) {
            $user->cancelDeletion();
        }
        if ($user->suspended_at !== null) {
            AccessLog::record($request, $user, 'login_failed');

            return $this->page(false, 'suspensa');
        }
        // O Google confirmou este endereço: a conta não precisa confirmar de novo.
        if (! $user->hasVerifiedEmail() && $verified && $email === mb_strtolower($user->email)) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }
        $this->signIn($request, $user, 'login_google');

        return redirect()->away($this->frontend('/'));
    }

    private function link(Request $request, string $sub): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User) {
            return $this->page(false, 'entre-primeiro');
        }
        $owner = User::where('google_id', $sub)->first();
        if ($owner && $owner->id !== $user->id) {
            return $this->page(true, 'em-uso');
        }
        if (! $owner) {
            $user->forceFill(['google_id' => $sub])->save();
            AccessLog::record($request, $user, 'google_linked');
        }

        return $this->page(true, 'ligado');
    }

    private function signIn(Request $request, User $user, string $event): void
    {
        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AccessLog::record($request, $user, $event);
    }

    /** @return array{sub: string, email: string, name: string, at: int}|null */
    private function signup(Request $request): ?array
    {
        $signup = $request->session()->get('google.signup');
        if (! is_array($signup) || ($signup['at'] ?? 0) < now()->subMinutes(self::SIGNUP_MINUTES)->timestamp) {
            return null;
        }

        return $signup;
    }

    /** Volta para a tela de entrar, ou para Conta quando ligava o Google, com `?google=` explicando. */
    private function page(bool $link, string $status): RedirectResponse
    {
        return redirect()->away($this->frontend(($link ? '/configuracoes/conta' : '/entrar')."?google={$status}"));
    }

    private function frontend(string $path): string
    {
        return rtrim((string) config('services.frontend_url'), '/').$path;
    }
}
