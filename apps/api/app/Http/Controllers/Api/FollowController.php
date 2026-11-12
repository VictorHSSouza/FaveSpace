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
        abort_unless(User::audienceVisibleTo($request->user())->whereKey($user->id)->exists(), 404);
        $followers = $user->followers()->whereNotIn('users.id', $request->user()->blockedUserIds())->withAudienceState($request->user())->withCount(['followers', 'following'])->orderBy('users.id')->paginate(25);

        return UserProfileResource::collection($followers);
    }

    public function following(Request $request, User $user)
    {
        abort_unless(User::audienceVisibleTo($request->user())->whereKey($user->id)->exists(), 404);
        $following = $user->following()->whereNotIn('users.id', $request->user()->blockedUserIds())->withAudienceState($request->user())->withCount(['followers', 'following'])->orderBy('users.id')->paginate(25);

        return UserProfileResource::collection($following);
    }
}
