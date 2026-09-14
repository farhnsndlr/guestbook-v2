<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visitor;
use App\Models\VisitorEmail;

class VisitorEmailPolicy
{
    public function create(User $user, Visitor $visitor): bool
    {
        $staffId = $user->hasRole(RoleName::STAFF->value) ? $user->staff?->id : null;

        return $staffId !== null && ($visitor->visits()->where('staff_id', $staffId)->exists()
            || $visitor->appointments()->where('staff_id', $staffId)->exists());
    }

    public function view(User $user, VisitorEmail $visitorEmail): bool
    {
        return $visitorEmail->user_id === $user->id
            || $user->hasRole(RoleName::ADMINISTRATOR->value);
    }
}
