<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\VisitSource;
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

    public function verify(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceVerify);
    }

    public function approve(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceApprove);
    }

    public function updateDirectorEmail(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        if ($this->isWalkInVisitCorrespondence($leadershipCorrespondence)) {
            return false;
        }

        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceVerify)
            || $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceApprove);
    }

    public function reject(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceReject);
    }

    public function requestRevision(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceReject);
    }

    public function forwardToLeadership(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceForward);
    }

    public function recordResponse(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceComplete);
    }

    public function complete(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceComplete);
    }

    public function export(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceExport);
    }

    private function secretaryCan(User $user, PermissionName $permission): bool
    {
        return $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value) && $user->can($permission->value);
    }

    private function isWalkInVisitCorrespondence(LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        if ($leadershipCorrespondence->appointment_id !== null || $leadershipCorrespondence->visit_id === null) {
            return false;
        }

        $leadershipCorrespondence->loadMissing('visit');

        return $leadershipCorrespondence->visit === null
            || $leadershipCorrespondence->visit->visit_source === VisitSource::WALK_IN->value;
    }
}
