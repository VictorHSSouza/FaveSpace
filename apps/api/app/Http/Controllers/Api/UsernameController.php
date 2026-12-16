<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Usernames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsernameController extends Controller
{
    /** Também serve ao cadastro, sem conta; com conta, o próprio nome e os guardados contam como livres. */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:100']]);
        $problem = Usernames::problem($data['username'], $request->user('sanctum'));

        return response()->json(['data' => [
            'username' => Usernames::normalize($data['username']),
            'available' => $problem === null,
            'reason' => $problem,
        ]]);
    }

    public function show(Request $request): JsonResponse
    {
        return $this->state($request->user());
    }

    /** A primeira escolha funciona antes de confirmar o e-mail (EnforceApiLimits). */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:100']]);

        return $this->state(Usernames::change($request->user(), $data['username']));
    }

    private function state(User $user): JsonResponse
    {
        return response()->json(['data' => [
            'username' => $user->username,
            'next_change_at' => Usernames::nextChangeAt($user)?->toISOString(),
            'suggestion' => $user->username === null ? Usernames::suggest($user->name) : null,
        ]]);
    }
}
