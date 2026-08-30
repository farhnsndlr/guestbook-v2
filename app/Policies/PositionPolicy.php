<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Position;
use App\Models\User;

class PositionPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::MASTER_DATA_VIEW->value);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Position $position): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::MASTER_DATA_VIEW->value);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::MASTER_DATA_MANAGE->value);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Position $position): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::MASTER_DATA_MANAGE->value);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Position $position): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::MASTER_DATA_MANAGE->value);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Position $position): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::MASTER_DATA_MANAGE->value);
    }
}
