<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountSecurityController extends Controller
{
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Password::sendResetLink($data);

        return response()->json(['message' => 'If the account exists, a reset link will be sent.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $status = Password::reset($data, function (User $user, string $password): void {
            DB::transaction(function () use ($user, $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'password_changed_at' => now()])->save();
                $user->revokeAllAccess();
            });
            AccessLog::record(request(), $user, 'password_reset');
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'The reset token is invalid or expired.']);
        }

        return response()->json(['message' => 'Password reset. Please log in again.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $user = $request->user();
            $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60), 'password_changed_at' => now()])->save();
            $user->revokeAllAccess();
        });
        AccessLog::record($request, $request->user(), 'password_changed');
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Password changed. Please log in again.']);
    }

    /** Conta criada pelo Google, sem senha própria: cria uma sem pedir a atual. */
    public function createPassword(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->password_changed_at !== null, 422, 'This account already has a password. Use the password change form.');
        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'confirmed']]);
        $user->forceFill(['password' => $data['password'], 'password_changed_at' => now()])->save();
        AccessLog::record($request, $user, 'password_created');

        return response()->json(['message' => 'Password created.', 'data' => ['has_password' => true]]);
    }

    /** Só quem tem senha própria desliga o Google, para não ficar sem forma de entrar. */
    public function unlinkGoogle(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->password_changed_at === null, 422, 'Create a password before unlinking Google.');
        if ($user->google_id !== null) {
            $user->forceFill(['google_id' => null])->save();
            AccessLog::record($request, $user, 'google_unlinked');
        }

        return response()->json(['message' => 'Google unlinked.', 'data' => ['google_linked' => false]]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'If necessary, a verification link will be sent.']);
    }

    /** Aberto pelo botão do e-mail: no navegador, leva a uma página do site em vez de responder JSON. */
    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse|RedirectResponse
    {
        $browser = str_contains((string) $request->header('Accept'), 'text/html');
        $user = $request->hasValidSignature() ? User::find($id) : null;
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $browser ? $this->verificationPage('expirado') : throw new InvalidSignatureException;
        }
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return $browser
            ? $this->verificationPage('ok')
            : response()->json(['message' => 'Email verified successfully.']);
    }

    private function verificationPage(string $status): RedirectResponse
    {
        return redirect()->away(rtrim((string) config('services.frontend_url'), '/')."/email-confirmado?status={$status}");
    }
}
