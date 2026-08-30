<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Feedback;
use App\Models\User;

class FeedbackPolicy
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
     * Staff may only view feedback for visits assigned to their own Staff
     * profile. A Staff user without a linked Staff record is denied.
     */
    protected function isStaffOwner(User $user, Feedback $feedback): bool
    {
        if (! $this->isStaffPortalUser($user)) {
            return false;
        }

        $staff = $user->staff;

        return $staff !== null && $feedback->visit?->staff_id === $staff->id;
    }

    public function viewAny(User $user): bool
    {
        if ($user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::FEEDBACK_VIEW->value);
    }

    public function view(User $user, Feedback $feedback): bool
    {
        if ($user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            return $feedback->visit?->visitor?->user_id === $user->id;
        }

        if ($user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        // Staff are isolated to feedback for their own assigned visits
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $feedback);
        }

        return $user->hasPermissionTo(PermissionName::FEEDBACK_VIEW->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::FEEDBACK_CREATE->value);
    }

    public function delete(User $user, Feedback $feedback): bool
    {
        if ($this->isStaffPortalUser($user)
            || $user->hasRole(RoleName::REGISTERED_VISITOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::FEEDBACK_DELETE->value);
    }
}
