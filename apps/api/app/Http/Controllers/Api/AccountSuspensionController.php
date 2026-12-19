<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountSuspensionRequest;
use App\Models\ModerationEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AccountSuspensionController extends Controller
{
    public function update(AccountSuspensionRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();
        $target = DB::transaction(function () use ($request, $user, $data): User {
            $target = User::lockForUpdate()->findOrFail($user->id);
            // Admin não é suspenso por ninguém; moderador, só por quem cuida dos papéis.
            abort_if($target->id === $request->user()->id || $target->hasRole('admin')
                || ($target->hasRole('moderator') && ! $request->user()->can('roles.manage')), 403);
            // Quem só pediu para excluir a conta não está suspenso: suspender troca a marca e tira o
            // pedido (a conta deixa de ser apagada sozinha e a pessoa não cancela entrando de novo).
            $before = $target->suspended_at !== null && ! $target->isPendingDeletion();
            $after = (bool) $data['suspended'];
            if ($before === $after) {
                return $target;
            }
            $target->forceFill(['suspended_at' => $after ? now() : null, 'deletion_requested_at' => null])->save();
            if ($after) {
                $target->revokeAllAccess();
            }
            ModerationEvent::record($request->user(), $after ? 'user_suspended' : 'user_reactivated', $data['reason'], 'user', $target->id, ['suspended' => $before], ['suspended' => $after], $target->id);

            return $target;
        });

        return response()->json(['data' => ['id' => $target->id, 'suspended' => $target->suspended_at !== null, 'suspended_at' => $target->suspended_at]]);
    }
}
