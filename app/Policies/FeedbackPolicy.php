<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Feedback;
use App\Models\User;

class FeedbackPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::FEEDBACK_VIEW->value);
    }

    public function view(User $user, Feedback $feedback): bool
    {
        if ($user->hasRole('Registered Visitor')) {
            return $feedback->visit->visitor->user_id === $user->id;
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
