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
            abort_if($target->id === $request->user()->id || $target->hasRole('admin'), 403);
            $before = $target->suspended_at !== null;
            $after = (bool) $data['suspended'];
            if ($before === $after) {
                return $target;
            }
            $target->forceFill(['suspended_at' => $after ? now() : null])->save();
            if ($after) {
                $target->revokeAllAccess();
            }
            ModerationEvent::record($request->user(), $after ? 'user_suspended' : 'user_reactivated', $data['reason'], 'user', $target->id, ['suspended' => $before], ['suspended' => $after], $target->id);

            return $target;
        });

        return response()->json(['data' => ['id' => $target->id, 'suspended' => $target->suspended_at !== null, 'suspended_at' => $target->suspended_at]]);
    }
}
