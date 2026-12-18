<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canView = (bool) $this->viewer_can_view_content;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'bio' => $this->when($canView, $this->bio),
            'avatar' => $this->avatar,
            'followers_count' => $this->when($canView && isset($this->followers_count), fn () => $this->followers_count),
            'following_count' => $this->when($canView && isset($this->following_count), fn () => $this->following_count),
            'visibility' => $this->visibility,
            'viewer_follow_requested' => (bool) $this->viewer_follow_requested,
            'follow_request_id' => $this->follow_request_id,
            'can_view_content' => $canView,
            'viewer_follows' => (bool) $this->viewer_follows,
            'viewer_notify_activity' => (bool) $this->viewer_notify_activity,
            'follows_viewer' => (bool) $this->follows_viewer,
            'viewer_blocked' => $this->when(isset($this->viewer_blocked), fn () => (bool) $this->viewer_blocked),
            'viewer_is_close_friend' => (bool) $this->viewer_is_close_friend,
            // Só na busca de pessoas: compatibilidade e capas favoritas (TasteCompatibility::cards).
            $this->mergeWhen(isset($this->taste_card), $this->taste_card ?? []),
        ];
    }
}
