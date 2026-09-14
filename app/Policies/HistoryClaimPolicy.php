<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\HistoryClaim;
use App\Models\User;

class HistoryClaimPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
    }

    public function view(User $user, HistoryClaim $historyClaim): bool
    {
        return $historyClaim->user_id === $user->id || $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::REGISTERED_VISITOR->value) && $user->hasVerifiedEmail();
    }

    public function review(User $user, HistoryClaim $historyClaim): bool
    {
        return $this->viewAny($user) && $historyClaim->status === 'Pending';
    }
}
