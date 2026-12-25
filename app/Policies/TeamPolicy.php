<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() && $user->isActive();
    }

    public function view(User $user, Team $team): bool
    {
        return $user->isOwner() && $user->isActive();
    }

    public function create(User $user): bool
    {
        return $user->isOwner() && $user->isActive();
    }

    public function update(User $user, Team $team): bool
    {
        return $user->isOwner() && $user->isActive();
    }

    public function delete(User $user, Team $team): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Team $team): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
