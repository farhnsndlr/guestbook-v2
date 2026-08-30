<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visit;

class VisitPolicy
{
    protected function isStaffPortalUser(User $user): bool
    {
        return $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([
                RoleName::ADMINISTRATOR->value,
                RoleName::FRONT_OFFICE->value,
            ]);
    }

    /**
     * Staff may only access visits assigned to their own Staff profile.
     * A Staff user without a linked Staff record is denied (never global).
     */
    protected function isStaffOwner(User $user, Visit $visit): bool
    {
        if (! $this->isStaffPortalUser($user)) {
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
        if ($this->isStaffPortalUser($user)) {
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
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $visit);
        }

        return $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_CHECK_IN->value);
    }

    public function update(User $user, Visit $visit): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value);
    }

    /**
     * Service-stage operations (start service / complete).
     */
    public function service(User $user, Visit $visit): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $visit);
        }

        return $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value);
    }

    public function delete(User $user, Visit $visit): bool
    {
        // Staff never delete visits; deletion is a back-office capability only.
        if ($this->isStaffPortalUser($user)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::VISITORS_DELETE->value);
    }
}
