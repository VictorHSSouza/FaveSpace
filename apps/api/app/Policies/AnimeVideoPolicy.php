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
        if (! $user->can('anime.view')) {
            return false;
        }

        if ($animeVideo->user_id === $user->id) {
            return true;
        }

        return (bool) $animeVideo->is_public;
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
