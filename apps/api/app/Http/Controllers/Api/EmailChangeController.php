<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChanged;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Trocar o e-mail, com a senha atual. O endereço novo só vale depois de aberto o link enviado a
 * ele; até lá, o atual continua. Serve também a quem ainda não confirmou o primeiro endereço.
 */
class EmailChangeController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'current_password' => ['required', 'current_password:sanctum'],
        ]);
        $email = Str::lower(trim($data['email']));
        if ($email === Str::lower($user->email)) {
            throw ValidationException::withMessages(['email' => 'This is already your email address.']);
        }
        // Mesma mensagem para endereço livre ou de outra conta não daria certo: quem pede a troca
        // precisa saber por que ela não vai valer.
        if (self::taken($email, $user)) {
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }
        $user->forceFill(['pending_email' => $email])->save();
        Notification::route('mail', $email)->notify((new ConfirmNewEmail($user->name, $this->link($user, $email)))->locale('pt_BR'));

        return response()->json(['data' => ['pending_email' => $email]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->user()->forceFill(['pending_email' => null])->save();

        return response()->json(['data' => ['pending_email' => null]]);
    }

    /** Aberto pelo botão do e-mail: no navegador, leva a uma página do site em vez de responder JSON. */
    public function confirm(Request $request, int $id, string $hash): JsonResponse|RedirectResponse
    {
        $browser = str_contains((string) $request->header('Accept'), 'text/html');
        $user = $request->hasValidSignature() ? User::find($id) : null;
        $pending = $user?->pending_email;
        if (! $pending || ! hash_equals(sha1($pending), $hash)) {
            return $browser ? $this->page('expirado') : throw new InvalidSignatureException;
        }
        if (self::taken($pending, $user)) {
            $user->forceFill(['pending_email' => null])->save();

            return $browser ? $this->page('em-uso') : response()->json(['message' => 'The email has already been taken.'], 409);
        }

        $old = $user->email;
        $wasVerified = $user->hasVerifiedEmail();
        DB::transaction(fn () => $user->forceFill(['email' => $pending, 'pending_email' => null, 'email_verified_at' => now()])->save());
        AccessLog::record($request, $user, 'email_changed');
        if (! $wasVerified) {
            event(new Verified($user));
        }
        Notification::route('mail', $old)->notify((new EmailChanged($user->name, $pending))->locale('pt_BR'));

        return $browser ? $this->page('trocado') : response()->json(['message' => 'Email changed.']);
    }

    private static function taken(string $email, User $user): bool
    {
        return User::query()->whereKeyNot($user->id)->whereRaw('LOWER(email) = ?', [$email])->exists();
    }

    private function link(User $user, string $email): string
    {
        return URL::temporarySignedRoute('email.change.confirm', now()->addMinutes((int) config('auth.verification.expire', 60)), [
            'id' => $user->id,
            'hash' => sha1($email),
        ]);
    }

    private function page(string $status): RedirectResponse
    {
        return redirect()->away(rtrim((string) config('services.frontend_url'), '/')."/email-confirmado?status={$status}");
    }
}
