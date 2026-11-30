<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfilePrivacyService
{
    public function __construct(private FollowService $follows) {}

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user = ContentVisibility::lockOwner($user->id);
            $before = $user->visibility;
            $user->fill($data)->save();
            if ($before !== $user->visibility) {
                $from = $user->visibility === 'private' ? 'public' : 'followers';
                $to = $user->visibility === 'private' ? 'followers' : 'public';
                $this->convertContent($user->id, $from, $to);
                if ($user->visibility === 'public') {
                    $this->follows->acceptPending($user);
                }
            }

            return $user;
        });
    }

    private function convertContent(int $owner, string $from, string $to): void
    {
        $change = ['visibility' => $to, 'is_public' => $to === 'public'];
        foreach (['franchise_lists', 'anime_videos', 'character_lists'] as $table) {
            DB::table($table)->where('user_id', $owner)->where('visibility', $from)->update($change);
        }
        $lists = fn () => DB::table('franchise_lists')->where('user_id', $owner)->select('id');
        $seasons = fn () => DB::table('anime_lists')->whereIn('franchise_list_id', $lists())->select('id');
        $characters = fn () => DB::table('character_lists')->where('user_id', $owner)->select('id');
        DB::table('character_list_reviews')->whereIn('character_list_id', $characters())->where('visibility', $from)->update($change);
        DB::table('franchise_list_reviews')->whereIn('franchise_list_id', $lists())->where('visibility', $from)->update($change);
        DB::table('anime_list_reviews')->whereIn('anime_list_id', $seasons())->where('visibility', $from)->update($change);
        DB::table('review_publications')->where(fn ($q) => $q->whereIn('franchise_list_id', $lists())->orWhereIn('anime_list_id', $seasons())->orWhereIn('character_list_id', $characters()))->where('history_visibility', $from)->update(['history_visibility' => $to]);
    }
}
