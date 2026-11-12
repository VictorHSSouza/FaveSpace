<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CloseFriendMembership;
use App\Models\User;
use App\Notifications\CloseFriendInvited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CloseFriendController extends Controller
{
    public function store(Request $request, User $user): JsonResponse
    {
        $owner = $request->user();
        abort_if($owner->id === $user->id, 422, 'You cannot invite yourself.');
        $membership = DB::transaction(function () use ($owner, $user): CloseFriendMembership {
            User::whereIn('id', [$owner->id, $user->id])->orderBy('id')->lockForUpdate()->get();
            abort_unless(User::active()->whereKey($user->id)->exists() && ! $owner->hasBlockedInteractionWith($user->id), 404);
            $membership = CloseFriendMembership::firstOrCreate(['owner_id' => $owner->id, 'member_id' => $user->id]);
            if ($membership->wasRecentlyCreated) {
                $user->notify(new CloseFriendInvited($membership->id, $owner->id));
            }

            return $membership;
        });

        return response()->json(['data' => $membership], $membership->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $items = CloseFriendMembership::availableTo($request->user())->where('owner_id', $request->user()->id)->whereNotNull('accepted_at')
            ->with('member:id,name,username,avatar')->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return response()->json($items);
    }

    public function invitations(Request $request): JsonResponse
    {
        $data = $request->validate(['direction' => ['sometimes', Rule::in(['sent', 'received'])]]);
        $column = ($data['direction'] ?? 'received') === 'sent' ? 'owner_id' : 'member_id';
        $items = CloseFriendMembership::availableTo($request->user())->where($column, $request->user()->id)->whereNull('accepted_at')
            ->with(['owner:id,name,username,avatar', 'member:id,name,username,avatar'])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return response()->json($items);
    }

    public function update(Request $request, CloseFriendMembership $membership): JsonResponse
    {
        abort_unless($membership->member_id === $request->user()->id, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['accepted', 'declined'])]]);

        return DB::transaction(function () use ($request, $membership, $data): JsonResponse {
            User::whereIn('id', [$membership->owner_id, $membership->member_id])->orderBy('id')->lockForUpdate()->get();
            $membership = CloseFriendMembership::availableTo($request->user())->lockForUpdate()->findOrFail($membership->id);
            if ($data['decision'] === 'declined') {
                abort_if($membership->accepted_at !== null, 422, 'Use removal to leave an accepted membership.');
                $membership->delete();

                return response()->json(['message' => 'Invitation declined.']);
            }
            if ($membership->accepted_at === null) {
                $membership->update(['accepted_at' => now()]);
            }

            return response()->json(['data' => $membership]);
        });
    }

    public function destroy(Request $request, CloseFriendMembership $membership): JsonResponse
    {
        abort_unless(in_array($request->user()->id, [$membership->owner_id, $membership->member_id], true), 404);
        DB::transaction(function () use ($membership): void {
            User::whereIn('id', [$membership->owner_id, $membership->member_id])->orderBy('id')->lockForUpdate()->get();
            CloseFriendMembership::whereKey($membership->id)->delete();
        });

        return response()->json(['message' => 'Membership removed.']);
    }
}
