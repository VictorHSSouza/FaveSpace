<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AudienceAccess
{
    public static function profile(Builder $query, User $viewer, string $visibility, string $owner): Builder
    {
        return $query->where(fn (Builder $allowed) => $allowed->where($owner, $viewer->id)->orWhere($visibility, 'public')
            ->orWhere(fn (Builder $followers) => $followers->where($visibility, 'private')->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows as profile_followers')
                ->whereColumn('profile_followers.following_id', $owner)->where('profile_followers.follower_id', $viewer->id))));
    }

    public static function constrain(Builder $query, User $viewer, string $visibility, string $owner): Builder
    {
        return $query->where(function (Builder $allowed) use ($viewer, $visibility, $owner): void {
            $allowed->where($owner, $viewer->id)
                ->orWhere(fn (Builder $public) => $public->where($visibility, 'public')->where(fn (Builder $profiles) => $profiles->whereNull($owner)
                    ->orWhereExists(fn ($users) => $users->selectRaw('1')->from('users as content_public_owner')->whereColumn('content_public_owner.id', $owner)->where('content_public_owner.visibility', 'public'))))
                ->orWhere(fn (Builder $followers) => $followers->where($visibility, 'followers')
                    ->whereExists(fn ($users) => $users->selectRaw('1')->from('users as content_private_owner')->whereColumn('content_private_owner.id', $owner)->where('content_private_owner.visibility', 'private'))
                    ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows as content_followers')->whereColumn('content_followers.following_id', $owner)->where('content_followers.follower_id', $viewer->id)))
                ->orWhere(fn (Builder $friends) => $friends->where($visibility, 'friends')
                    ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows as audience_outgoing')->whereColumn('audience_outgoing.follower_id', $owner)->where('audience_outgoing.following_id', $viewer->id))
                    ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows as audience_incoming')->whereColumn('audience_incoming.following_id', $owner)->where('audience_incoming.follower_id', $viewer->id)))
                ->orWhere(fn (Builder $close) => $close->where($visibility, 'close_friends')
                    ->whereExists(fn ($members) => $members->selectRaw('1')->from('close_friend_memberships as audience_members')->whereColumn('audience_members.owner_id', $owner)->where('audience_members.member_id', $viewer->id)));
        });
    }
}
