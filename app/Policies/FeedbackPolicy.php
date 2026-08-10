<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Feedback;
use App\Models\User;

class FeedbackPolicy
{
    /**
     * Staff may only view feedback for visits assigned to their own Staff
     * profile. A Staff user without a linked Staff record is denied.
     */
    protected function isStaffOwner(User $user, Feedback $feedback): bool
    {
        if (! $user->hasRole(RoleName::STAFF->value)) {
            return false;
        }

        $staff = $user->staff;

        return $staff !== null && $feedback->visit?->staff_id === $staff->id;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::FEEDBACK_VIEW->value);
    }

    public function view(User $user, Feedback $feedback): bool
    {
        if ($user->hasRole('Registered Visitor')) {
            return $feedback->visit->visitor->user_id === $user->id;
        }

        // Staff are isolated to feedback for their own assigned visits
        if ($user->hasRole(RoleName::STAFF->value)) {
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
        return $user->hasPermissionTo(PermissionName::FEEDBACK_DELETE->value);
    }
}
