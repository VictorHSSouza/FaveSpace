<?php

namespace App\Policies;

use App\Models\AnimeVideo;
use App\Models\User;

class AnimeVideoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function view(User $user, AnimeVideo $animeVideo): bool
    {
        return AnimeVideo::visibleTo($user)->whereKey($animeVideo->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function update(User $user, AnimeVideo $animeVideo): bool
    {
        return $user->can('anime.view') && $animeVideo->user_id === $user->id;
    }

    public function delete(User $user, AnimeVideo $animeVideo): bool
    {
        return $user->can('anime.view') && $animeVideo->user_id === $user->id;
    }
}
