<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CloseFriendMembership;
use App\Models\User;
use App\Services\FollowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CloseFriendController extends Controller
{
    public function store(Request $request, User $user, FollowService $follows): JsonResponse
    {
        $owner = $request->user();
        abort_if($owner->id === $user->id, 422, 'You cannot add yourself.');
        $membership = DB::transaction(function () use ($owner, $user, $follows): CloseFriendMembership {
            $follows->lockPair($owner->id, $user->id);
            $follow = DB::table('follows')->where('follower_id', $user->id)->where('following_id', $owner->id)->first();
            abort_unless($follow, 422, 'Close friends must be effective followers.');

            return CloseFriendMembership::firstOrCreate(['owner_id' => $owner->id, 'member_id' => $user->id], ['follow_id' => $follow->id, 'accepted_at' => now()]);
        });

        return response()->json(['data' => $membership], $membership->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $items = CloseFriendMembership::availableTo($request->user())->where('owner_id', $request->user()->id)
            ->with('member:id,name,username,avatar')->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return response()->json($items);
    }

    public function invitations(): JsonResponse
    {
        return response()->json(['message' => 'Close friends are now managed directly from effective followers.'], 410);
    }

    public function update(Request $request, string $membership): JsonResponse
    {
        return $this->invitations();
    }

    public function destroy(Request $request, CloseFriendMembership $membership, FollowService $follows): JsonResponse
    {
        abort_unless(in_array($request->user()->id, [$membership->owner_id, $membership->member_id], true), 404);
        DB::transaction(function () use ($membership, $follows): void {
            $follows->lockPair($membership->owner_id, $membership->member_id);
            CloseFriendMembership::whereKey($membership->id)->delete();
        });

        return response()->json(['message' => 'Membership removed.']);
    }
}
