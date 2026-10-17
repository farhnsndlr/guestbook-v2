<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\LeadershipCorrespondence;
use App\Models\User;

class LeadershipCorrespondencePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceView);
    }

    public function view(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return $this->viewAny($user);
    }

    public function verify(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceVerify);
    }

    public function approve(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceApprove);
    }

    public function updateDirectorEmail(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceVerify)
            || $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceApprove);
    }

    public function reject(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceReject);
    }

    public function requestRevision(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceReject);
    }

    public function forwardToLeadership(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceForward);
    }

    public function recordResponse(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceComplete);
    }

    public function complete(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceComplete);
    }

    public function export(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceExport);
    }

    private function secretaryCan(User $user, PermissionName $permission): bool
    {
        return $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value) && $user->can($permission->value);
    }
}
