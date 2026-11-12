<?php

namespace App\Policies;

use App\Models\AnimeList;
use App\Models\FranchiseList;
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

        $animeList->loadMissing('franchiseList');

        if ($animeList->franchiseList?->user_id === $user->id) {
            return true;
        }

        return $animeList->franchiseList && FranchiseList::visibleTo($user)->whereKey($animeList->franchise_list_id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function update(User $user, AnimeList $animeList): bool
    {
        $animeList->loadMissing('franchiseList');

        return $user->can('anime.view')
            && $animeList->franchiseList?->user_id === $user->id;
    }

    public function delete(User $user, AnimeList $animeList): bool
    {
        $animeList->loadMissing('franchiseList');

        return $user->can('anime.view')
            && $animeList->franchiseList?->user_id === $user->id;
    }
}
