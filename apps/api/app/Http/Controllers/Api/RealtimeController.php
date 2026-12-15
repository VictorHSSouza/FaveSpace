<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Realtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class RealtimeController extends Controller
{
    /** Assina a entrada no canal privado: cada pessoa só escuta o próprio. */
    public function authorizeChannel(Request $request): mixed
    {
        abort_unless(Realtime::enabled(), 404);
        $request->validate(['socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'], 'channel_name' => ['required', 'string', 'max:100']]);
        Broadcast::channel('user.{id}', fn (User $user, string $id) => $id === (string) $user->id);

        return Broadcast::auth($request);
    }
}
