<?php

namespace App\Policies;

use App\Models\AnimeList;
use App\Models\User;

class AnimeListPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function view(User $user, AnimeList $animeList): bool
    {
        if (! $user->can('anime.view')) {
            return false;
        }

        if ($animeList->user_id === $user->id) {
            return true;
        }

        return (bool) $animeList->is_public;
    }

    public function create(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function update(User $user, AnimeList $animeList): bool
    {
        return $user->can('anime.view') && $animeList->user_id === $user->id;
    }

    public function delete(User $user, AnimeList $animeList): bool
    {
        return $user->can('anime.view') && $animeList->user_id === $user->id;
    }
}
