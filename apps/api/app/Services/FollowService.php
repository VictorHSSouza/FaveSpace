<?php

namespace App\Services;

use App\Models\FollowRequest;
use App\Models\User;
use App\Notifications\FollowAccepted;
use App\Notifications\FollowRequested;
use Illuminate\Support\Facades\DB;

class FollowService
{
    public function lockPair(int $first, int $second): array
    {
        $users = User::active()->whereIn('id', [$first, $second])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($users->count() === 2, 404);
        abort_if($users[$first]->hasBlockedInteractionWith($second), 404);

        return [$users[$first], $users[$second]];
    }

    public function follow(User $requester, User $target): array
    {
        abort_if($requester->id === $target->id, 422, 'You cannot follow yourself.');

        return DB::transaction(function () use ($requester, $target): array {
            [$requester, $target] = $this->lockPair($requester->id, $target->id);
            if (DB::table('follows')->where('follower_id', $requester->id)->where('following_id', $target->id)->exists()) {
                return ['status' => 'following', 'follow_request_id' => null];
            }
            if ($target->visibility === 'public') {
                DB::table('follows')->insert(['follower_id' => $requester->id, 'following_id' => $target->id, 'created_at' => now(), 'updated_at' => now()]);
                FollowRequest::where('requester_id', $requester->id)->where('target_id', $target->id)->delete();

                return ['status' => 'following', 'follow_request_id' => null];
            }
            $pending = FollowRequest::firstOrCreate(['requester_id' => $requester->id, 'target_id' => $target->id]);
            if ($pending->wasRecentlyCreated) {
                $target->notify(new FollowRequested($pending->id, $requester->id));
            }

            return ['status' => 'requested', 'follow_request_id' => $pending->id];
        });
    }

    public function remove(User $requester, User $target): void
    {
        abort_if($requester->id === $target->id, 422, 'You cannot follow yourself.');
        DB::transaction(function () use ($requester, $target): void {
            $this->lockPair($requester->id, $target->id);
            FollowRequest::where('requester_id', $requester->id)->where('target_id', $target->id)->delete();
            DB::table('follows')->where('follower_id', $requester->id)->where('following_id', $target->id)->delete();
        });
    }

    public function decide(FollowRequest $request, User $actor, string $decision): void
    {
        abort_unless($request->target_id === $actor->id, 404);
        DB::transaction(function () use ($request, $actor, $decision): void {
            $this->lockPair($request->requester_id, $actor->id);
            $pending = FollowRequest::availableTo($actor)->lockForUpdate()->findOrFail($request->id);
            if ($decision === 'accepted') {
                $this->acceptLocked($pending);
            } else {
                $pending->delete();
            }
        });
    }

    public function acceptPending(User $target): void
    {
        FollowRequest::with('requester')->where('target_id', $target->id)->orderBy('id')->chunkById(200, function ($requests): void {
            foreach ($requests as $request) {
                $this->acceptLocked($request);
            }
        });
    }

    private function acceptLocked(FollowRequest $request): void
    {
        $created = DB::table('follows')->insertOrIgnore(['follower_id' => $request->requester_id, 'following_id' => $request->target_id, 'created_at' => now(), 'updated_at' => now()]);
        $follow = DB::table('follows')->where('follower_id', $request->requester_id)->where('following_id', $request->target_id)->first();
        if ($created) {
            $request->requester->notify(new FollowAccepted($follow->id, $request->target_id));
        }
        $request->delete();
    }
}
