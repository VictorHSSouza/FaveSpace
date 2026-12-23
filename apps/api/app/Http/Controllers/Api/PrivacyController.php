<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePrivacyRequest;
use App\Models\User;
use App\Services\ProfilePrivacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrivacyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request->user());
    }

    public function update(UpdatePrivacyRequest $request, ProfilePrivacyService $privacy): JsonResponse
    {
        $user = $privacy->updateSettings($request->user(), $request->validated());

        return $this->respond($user);
    }

    private function respond(User $user): JsonResponse
    {
        $user = User::query()->findOrFail($user->id);

        return response()->json(['data' => [
            'visibility' => $user->visibility,
            'default_visibility' => $user->defaultContentVisibility(),
            'allowed_visibilities' => ProfilePrivacyService::allowedAudiences($user->visibility),
            'show_spoilers' => (bool) $user->show_spoilers,
            'favorites_visibility' => $user->favorites_visibility,
            'message_privacy' => $user->message_privacy ?? 'everyone',
        ]]);
    }
}
