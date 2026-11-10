<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserProfileResource;
use App\Models\User;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request, User $user)
    {
        $user->loadCount(['followers', 'following']);

        $user->setAttribute('viewer_follows', $request->user()->following()->where('users.id', $user->id)->exists());

        return new UserProfileResource($user);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $user->loadCount(['followers', 'following']);

        return new UserProfileResource($user);
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $user->update($request->validated());
        $user->loadCount(['followers', 'following']);

        return new UserProfileResource($user);
    }
}
