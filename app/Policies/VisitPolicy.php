<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\VisitSource;
use App\Models\User;
use App\Models\Visit;
use App\Services\MeetingAssignmentService;

class VisitPolicy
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
     * Staff may only access visits assigned to their own Staff profile.
     * A Staff user without a linked Staff record is denied (never global).
     */
    protected function isStaffOwner(User $user, Visit $visit): bool
    {
        if (! $this->isStaffPortalUser($user)) {
            return false;
        }

        $staff = $user->staff;

        return $staff !== null && $staff->id === $visit->staff_id;
    }

    protected function isLeadershipSecretaryForVisit(User $user, Visit $visit): bool
    {
        if (! $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
            return false;
        }

        if (! $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceView->value)) {
            return false;
        }

        $visit->loadMissing(['service', 'team']);
        $isLeadershipVisit = $visit->leadershipCorrespondence()->exists()
            || ($visit->service !== null && $visit->service->isLeadershipCorrespondence());

        if (! $isLeadershipVisit) {
            return false;
        }

        $staffId = $user->relationLoaded('staff')
            ? $user->staff?->id
            : $user->staff()->value('id');

        return $staffId !== null
            && $visit->staff_id === $staffId
            && $visit->team !== null
            && $visit->team->code === 'SEKPRI';
    }

    protected function isAssignedSekpriForWalkInVerification(User $user, Visit $visit): bool
    {
        if (! $this->isLeadershipSecretaryForVisit($user, $visit)) {
            return false;
        }

        if (! $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceVerify->value)) {
            return false;
        }

        return $visit->visit_source === VisitSource::WALK_IN->value
            && $visit->appointment_id === null
            && $visit->assigned_by !== null
            && $visit->assigned_at !== null
            && app(MeetingAssignmentService::class)->hasCompleteAssignment($visit);
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    public function view(User $user, Visit $visit): bool
    {
        if ($user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            return $user->visitor !== null && $user->visitor->id === $visit->visitor_id;
        }

        // Staff are isolated to their own assigned visits
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $visit);
        }

        if ($this->isLeadershipSecretaryForVisit($user, $visit)) {
            return true;
        }

        return $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::VISITORS_CREATE->value)
            || $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_CHECK_IN->value);
    }

    /**
     * Reception-stage verification.
     *
     * Front Office and Administrator perform reception globally;
     * Staff and assigned SEKPRI PICs are isolated to their own assigned visits.
     */
    public function reception(User $user, Visit $visit): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $visit);
        }

        if ($this->isAssignedSekpriForWalkInVerification($user, $visit)) {
            return true;
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_CHECK_IN->value);
    }

    public function update(User $user, Visit $visit): bool
    {
        if ($this->isStaffPortalUser($user) || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value);
    }

    /**
     * Upload an initial assignment letter when not yet present.
     * Front Office may upload a follow-up letter if missing, without granting replace or delete rights.
     */
    public function uploadLetter(User $user, Visit $visit): bool
    {
        if ($this->update($user, $visit)) {
            return true;
        }

        if ($user->hasPermissionTo(PermissionName::VISITS_LETTER_UPLOAD->value)) {
            return $visit->assignmentLetter === null;
        }

        return false;
    }

    /**
     * Service-stage operations (start service / complete).
     *
     * Front Office and Administrator perform service operations globally;
     * Staff are isolated to their own assigned visits.
     */
    public function service(User $user, Visit $visit): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $visit);
        }

        if ($this->isLeadershipSecretaryForVisit($user, $visit)
            && $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceComplete->value)) {
            return true;
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value);
    }

    public function assign(User $user, Visit $visit): bool
    {
        return ! $user->hasRole(RoleName::REGISTERED_VISITOR->value)
            && ! $this->isStaffPortalUser($user)
            && $user->hasPermissionTo(PermissionName::VISITS_ASSIGN->value);
    }

    public function viewAssignmentHistory(User $user, Visit $visit): bool
    {
        return ! $user->hasRole(RoleName::REGISTERED_VISITOR->value)
            && $this->view($user, $visit)
            && $user->hasPermissionTo(PermissionName::ASSIGNMENT_HISTORY_VIEW->value);
    }

    public function recordResult(User $user, Visit $visit): bool
    {
        return $visit->visit_status === 'Completed' && $this->service($user, $visit);
    }

    public function delete(User $user, Visit $visit): bool
    {
        // Staff and Front Office never delete visits; deletion is an administrator capability only.
        if ($this->isStaffPortalUser($user) || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::VISITORS_DELETE->value);
    }
}
