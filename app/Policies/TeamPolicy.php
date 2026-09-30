<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::TEAMS_VIEW->value);
    }

    public function view(User $user, Team $team): bool
    {
        if (! $user->hasPermissionTo(PermissionName::TEAMS_VIEW->value)) {
            return false;
        }

        if (! $user->hasRole(RoleName::STAFF->value)) {
            return true;
        }

        return $user->staff?->activeTeams()->whereKey($team->id)->exists() ?? false;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::TEAMS_CREATE->value);
    }

    public function update(User $user, Team $team): bool
    {
        return $user->hasPermissionTo(PermissionName::TEAMS_UPDATE->value);
    }

    public function manageMembers(User $user, Team $team): bool
    {
        return $user->hasPermissionTo(PermissionName::TEAMS_MANAGE_MEMBERS->value);
    }

    public function manageServices(User $user, Team $team): bool
    {
        return $user->hasPermissionTo(PermissionName::TEAMS_MANAGE_SERVICES->value);
    }

    public function delete(User $user, Team $team): bool
    {
        return $user->hasPermissionTo(PermissionName::TEAMS_UPDATE->value);
    }
}
