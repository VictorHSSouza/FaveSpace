<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserProfileResource;
use App\Models\User;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function follow(Request $request, User $user)
    {
        $follower = $request->user();

        if ($follower->id === $user->id) {
            return response()->json([
                'message' => 'You cannot follow yourself.',
            ], 422);
        }

        $follower->following()->syncWithoutDetaching([$user->id]);

        return response()->json([
            'message' => 'User followed successfully.',
        ], 200);
    }

    public function unfollow(Request $request, User $user)
    {
        $request->user()->following()->detach($user->id);

        return response()->json([
            'message' => 'User unfollowed successfully.',
        ], 200);
    }

    public function followers(Request $request, User $user)
    {
        $followers = $user->followers()->whereNotIn('users.id', $request->user()->blockedUserIds())->withCount(['followers', 'following'])->orderBy('users.id')->paginate(25);

        return UserProfileResource::collection($followers);
    }

    public function following(Request $request, User $user)
    {
        $following = $user->following()->whereNotIn('users.id', $request->user()->blockedUserIds())->withCount(['followers', 'following'])->orderBy('users.id')->paginate(25);

        return UserProfileResource::collection($following);
    }
}
