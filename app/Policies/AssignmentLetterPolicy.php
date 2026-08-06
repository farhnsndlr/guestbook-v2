<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\AssignmentLetter;
use App\Models\User;

class AssignmentLetterPolicy
{
    /**
     * Determine whether the user can upload/create a letter.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_CREATE->value)
            || $user->hasPermissionTo(PermissionName::VERIFICATION_VERIFY->value);
    }

    /**
     * Determine whether the user can view the letter.
     */
    public function view(User $user, AssignmentLetter $letter): bool
    {
        return $user->hasPermissionTo(PermissionName::VERIFICATION_VIEW->value)
            || $user->hasPermissionTo(PermissionName::APPOINTMENTS_VIEW->value);
    }

    /**
     * Determine whether the user can delete the letter.
     */
    public function delete(User $user, AssignmentLetter $letter): bool
    {
        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_CREATE->value)
            || $user->hasPermissionTo(PermissionName::VERIFICATION_VERIFY->value);
    }
}
