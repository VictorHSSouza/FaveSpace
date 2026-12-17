<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountDeletionController extends Controller
{
    /** Frase que a pessoa digita para confirmar. */
    public const CONFIRMATION = 'excluir minha conta';

    /**
     * Pede a exclusão da conta. Ela some na hora para os outros e é apagada de vez depois de
     * User::DELETION_GRACE_DAYS dias; entrar de novo antes disso cancela.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'confirmation' => ['required', 'string', 'max:100'],
        ]);
        if (mb_strtolower(trim($data['confirmation'])) !== self::CONFIRMATION) {
            throw ValidationException::withMessages(['confirmation' => 'Type "'.self::CONFIRMATION.'" to confirm.']);
        }
        $user = $request->user();
        // Administração sai do cargo antes, para o site não ficar sem quem cuide dele.
        abort_if($user->hasRole('admin'), 422, 'Admin accounts cannot be deleted here.');

        DB::transaction(fn () => User::lockForUpdate()->findOrFail($user->id)->requestDeletion());
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $requestedAt = $user->fresh()->deletion_requested_at;

        return response()->json(['data' => [
            'deletion_requested_at' => $requestedAt,
            'deletes_at' => $requestedAt->copy()->addDays(User::DELETION_GRACE_DAYS),
        ]], 202);
    }
}
