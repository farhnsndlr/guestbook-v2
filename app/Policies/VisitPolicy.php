<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visit;

class VisitPolicy
{
    /**
     * Staff may only access visits assigned to their own Staff profile.
     * A Staff user without a linked Staff record is denied (never global).
     */
    protected function isStaffOwner(User $user, Visit $visit): bool
    {
        if (! $user->hasRole(RoleName::STAFF->value)) {
            return false;
        }

        $staff = $user->staff;

        return $staff !== null && $staff->id === $visit->staff_id;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    public function view(User $user, Visit $visit): bool
    {
        // Staff are isolated to their own assigned visits
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $visit);
        }

        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_CREATE->value)
            || $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_CHECK_IN->value);
    }

    /**
     * Reception-stage operations (verify / check-in / waiting).
     *
     * Front Office performs the reception workflow; the service-stage
     * workflow (start-service / complete) stays with the assigned Staff.
     */
    public function reception(User $user, Visit $visit): bool
    {
        // Staff service role does not run reception on other staff's visits.
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $visit);
        }

        return $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_CHECK_IN->value);
    }

    public function update(User $user, Visit $visit): bool
    {
        // Staff are isolated to their own assigned visits
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $visit);
        }

        return $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value);
    }

    public function delete(User $user, Visit $visit): bool
    {
        // Staff are isolated to their own assigned visits
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $visit);
        }

        return $user->hasPermissionTo(PermissionName::VISITORS_DELETE->value);
    }
}
