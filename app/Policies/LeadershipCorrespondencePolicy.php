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
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceVerify);
    }

    public function approve(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceApprove);
    }

    public function updateDirectorEmail(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        if ($this->isWalkInVisitCorrespondence($leadershipCorrespondence)) {
            return false;
        }

        if (! $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)) {
            return false;
        }

        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceVerify)
            || $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceApprove);
    }

    public function reject(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceReject);
    }

    public function requestRevision(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceReject);
    }

    public function forwardToLeadership(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceForward);
    }

    public function recordResponse(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceComplete);
    }

    public function complete(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        return ! $this->isWalkInVisitCorrespondence($leadershipCorrespondence)
            && $this->matchesAssignedAppointmentSecretary($user, $leadershipCorrespondence)
            && $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceComplete);
    }

    public function export(User $user): bool
    {
        return $this->secretaryCan($user, PermissionName::LeadershipCorrespondenceExport);
    }

    private function matchesAssignedAppointmentSecretary(User $user, LeadershipCorrespondence $leadershipCorrespondence): bool
    {
        if ($leadershipCorrespondence->appointment_id === null) {
            return true;
        }

        $leadershipCorrespondence->loadMissing('appointment.team');
        $appointment = $leadershipCorrespondence->appointment;
        if (! $appointment || $appointment->staff_id === null || $appointment->assigned_at === null) {
            return true;
        }

        $staffId = $user->relationLoaded('staff') ? $user->staff?->id : $user->staff()->value('id');

        return $staffId !== null && $appointment->staff_id === $staffId;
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
