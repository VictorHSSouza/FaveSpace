<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CloseFriendMembership;
use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserBlockController extends Controller
{
    public function store(Request $request, User $user): JsonResponse
    {
        abort_if($user->id === $request->user()->id, 422, 'You cannot block yourself.');
        DB::transaction(function () use ($request, $user): void {
            User::whereIn('id', [$request->user()->id, $user->id])->orderBy('id')->lockForUpdate()->get();
            CloseFriendMembership::where(fn ($q) => $q->where('owner_id', $request->user()->id)->where('member_id', $user->id))
                ->orWhere(fn ($q) => $q->where('owner_id', $user->id)->where('member_id', $request->user()->id))->delete();
            FollowRequest::where(fn ($q) => $q->where('requester_id', $request->user()->id)->where('target_id', $user->id))
                ->orWhere(fn ($q) => $q->where('requester_id', $user->id)->where('target_id', $request->user()->id))->delete();
            UserBlock::firstOrCreate(['blocker_id' => $request->user()->id, 'blocked_id' => $user->id]);
            DB::table('follows')->where(fn ($query) => $query->where('follower_id', $request->user()->id)->where('following_id', $user->id))
                ->orWhere(fn ($query) => $query->where('follower_id', $user->id)->where('following_id', $request->user()->id))->delete();
        });

        return response()->json(['message' => 'User blocked.']);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        UserBlock::where('blocker_id', $request->user()->id)->where('blocked_id', $user->id)->delete();

        return response()->json(['message' => 'User unblocked.']);
    }

    public function index(Request $request): JsonResponse
    {
        $blocks = UserBlock::with('blocked:id,name,username,avatar')->where('blocker_id', $request->user()->id)->orderByDesc('id')->paginate(25);

        return response()->json($blocks);
    }
}
