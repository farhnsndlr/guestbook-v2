<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use App\Models\Visit;

class VisitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    public function view(User $user, Visit $visit): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_CREATE->value)
            || $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_CHECK_IN->value);
    }

    public function update(User $user, Visit $visit): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value);
    }

    public function delete(User $user, Visit $visit): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_DELETE->value);
    }
}
