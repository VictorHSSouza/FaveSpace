<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserProfileResource;
use App\Models\User;
use App\Services\FollowService;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function follow(Request $request, User $user, FollowService $follows)
    {
        $state = $follows->follow($request->user(), $user);

        return response()->json(['message' => $state['status'] === 'following' ? 'User followed successfully.' : 'Follow request sent.', 'data' => $state], $state['status'] === 'following' ? 200 : 202);
    }

    public function update(Request $request, User $user, FollowService $follows)
    {
        $request->validate(['notify_activity' => ['required', 'boolean']]);
        $follows->notifyActivity($request->user(), $user, $request->boolean('notify_activity'));

        return response()->json(['message' => 'Follow updated.', 'data' => ['notify_activity' => $request->boolean('notify_activity')]]);
    }

    public function unfollow(Request $request, User $user, FollowService $follows)
    {
        $follows->remove($request->user(), $user);

        return response()->json(['message' => 'User unfollowed successfully.']);
    }

    public function removeFollower(Request $request, User $user, FollowService $follows)
    {
        $follows->remove($user, $request->user());

        return response()->json(['message' => 'Follower removed.']);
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
