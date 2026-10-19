<?php

namespace App\Policies;

use App\Models\FranchiseList;
use App\Models\User;

class FranchiseListPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function view(User $user, FranchiseList $franchiseList): bool
    {
        if (! $user->can('anime.view')) {
            return false;
        }

        if ($franchiseList->user_id === $user->id) {
            return true;
        }

        return (bool) $franchiseList->is_public;
    }

    public function create(User $user): bool
    {
        return $user->can('anime.view');
    }

    public function update(User $user, FranchiseList $franchiseList): bool
    {
        return $user->can('anime.view') && $franchiseList->user_id === $user->id;
    }

    public function delete(User $user, FranchiseList $franchiseList): bool
    {
        return $user->can('anime.view') && $franchiseList->user_id === $user->id;
    }
}
