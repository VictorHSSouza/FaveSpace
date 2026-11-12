<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AudienceAccess
{
    public static function constrain(Builder $query, User $viewer, string $visibility, string $owner): Builder
    {
        return $query->where(function (Builder $allowed) use ($viewer, $visibility, $owner): void {
            $allowed->where($owner, $viewer->id)->orWhere($visibility, 'public')
                ->orWhere(function (Builder $friends) use ($viewer, $visibility, $owner): void {
                    $friends->where($visibility, 'friends')
                        ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows as audience_outgoing')
                            ->whereColumn('audience_outgoing.follower_id', $owner)->where('audience_outgoing.following_id', $viewer->id))
                        ->whereExists(fn ($follows) => $follows->selectRaw('1')->from('follows as audience_incoming')
                            ->whereColumn('audience_incoming.following_id', $owner)->where('audience_incoming.follower_id', $viewer->id));
                })->orWhere(function (Builder $close) use ($viewer, $visibility, $owner): void {
                    $close->whereIn($visibility, ['friends', 'close_friends'])
                        ->whereExists(fn ($members) => $members->selectRaw('1')->from('close_friend_memberships as audience_members')
                            ->whereColumn('audience_members.owner_id', $owner)->where('audience_members.member_id', $viewer->id)->whereNotNull('audience_members.accepted_at'));
                });
        });
    }
}
