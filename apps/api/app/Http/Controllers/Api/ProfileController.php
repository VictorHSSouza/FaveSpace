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
        $user = User::withAudienceState($request->user())->withCount(['followers', 'following'])->findOrFail($user->id);

        return new UserProfileResource($user);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $user = User::withAudienceState($request->user())->withCount(['followers', 'following'])->findOrFail($user->id);

        return new UserProfileResource($user);
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $user->update($request->validated());
        $user = User::withAudienceState($request->user())->withCount(['followers', 'following'])->findOrFail($user->id);

        return new UserProfileResource($user);
    }
}
