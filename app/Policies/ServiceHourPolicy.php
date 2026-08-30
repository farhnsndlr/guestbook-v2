<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\ServiceHour;
use App\Models\User;

class ServiceHourPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->can(PermissionName::SERVICE_HOURS_VIEW->value);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ServiceHour $serviceHour): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->can(PermissionName::SERVICE_HOURS_VIEW->value);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->can(PermissionName::SERVICE_HOURS_MANAGE->value);
    }

    /**
     * Determine whether the user can update the model / schedules.
     */
    public function update(User $user, ?ServiceHour $serviceHour = null): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->can(PermissionName::SERVICE_HOURS_MANAGE->value);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ServiceHour $serviceHour): bool
    {
        return $user->hasRole(RoleName::ADMINISTRATOR->value);
    }
}
