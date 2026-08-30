<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;

class VisitorPolicy
{
    /**
     * Staff use visitor data only through records assigned to their profile.
     * Administrator and Front Office keep their existing global access.
     */
    private function isRestrictedStaff(User $user): bool
    {
        return $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([
                RoleName::ADMINISTRATOR->value,
                RoleName::FRONT_OFFICE->value,
            ]);
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        if ($this->isRestrictedStaff($user)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Visitor $visitor): bool
    {
        if ($this->isRestrictedStaff($user)) {
            $staffId = Staff::query()
                ->where('user_id', $user->id)
                ->first(['id'])
                ?->id;

            if ($staffId === null) {
                return false;
            }

            return $visitor->appointments()->where('staff_id', $staffId)->exists()
                || $visitor->visits()->where('staff_id', $staffId)->exists();
        }

        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_CREATE->value);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Visitor|string $visitor): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_EDIT->value);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Visitor|string $visitor): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_DELETE->value);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Visitor $visitor): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_DELETE->value);
    }
}
