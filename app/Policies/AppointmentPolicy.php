<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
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
     * Staff may only access appointments assigned to their own Staff profile.
     * A Staff user without a linked Staff record is denied (never global).
     */
    protected function isStaffOwner(User $user, Appointment $appointment): bool
    {
        if (! $this->isStaffPortalUser($user)) {
            return false;
        }

        $staff = $user->staff;

        return $staff !== null && $staff->id === $appointment->staff_id;
    }

    protected function isLeadershipSecretaryForAppointment(User $user, Appointment $appointment): bool
    {
        if (! $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
            return false;
        }

        if (! $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceView->value)) {
            return false;
        }

        return $appointment->leadershipCorrespondence()->exists()
            || ($appointment->service !== null && $appointment->service->isLeadershipCorrespondence());
    }

    /**
     * Only the SEKPRI staff member officially assigned as PIC may operate on a Leadership Correspondence appointment.
     */
    protected function isAssignedLeadershipSecretary(User $user, Appointment $appointment): bool
    {
        if (! $this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return false;
        }

        $staff = $user->relationLoaded('staff') ? $user->staff : $user->staff()->first();
        if (! $staff || $appointment->staff_id !== $staff->id || $appointment->assigned_at === null) {
            return false;
        }

        $team = $appointment->relationLoaded('team') ? $appointment->team : $appointment->team()->first();

        return $team !== null && $team->code === 'SEKPRI';
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_VIEW->value);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Appointment $appointment): bool
    {
        // Registered visitors can only view their own appointments
        if ($user->hasRole('Registered Visitor')) {
            return $appointment->visitor?->user_id === $user->id;
        }

        // Staff are isolated to their own assigned appointments
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $appointment);
        }

        if ($this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return true;
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_VIEW->value);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_CREATE->value);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Appointment $appointment): bool
    {
        // Registered visitors may edit their own appointment only while it is
        // still Pending (pre-review). Approved/Rejected/Cancelled/No Show are
        // locked; rescheduling must go through the review-gated workflow.
        if ($user->hasRole('Registered Visitor')) {
            return $appointment->visitor->user_id === $user->id
                && $appointment->status === 'Pending';
        }

        // Staff and Front Office cannot perform administrative edit on appointments
        if ($this->isStaffPortalUser($user) || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Cancellation of an appointment.
     *
     * Registered Visitors may cancel their own Pending/Approved appointment.
     * Staff and Front Office do not cancel; administrative cancel requires the review permission.
     */
    public function cancel(User $user, Appointment $appointment): bool
    {
        if ($user->hasRole('Registered Visitor')) {
            return $appointment->visitor->user_id === $user->id
                && in_array($appointment->status, ['Pending', 'Approved'], true);
        }

        if ($this->isStaffPortalUser($user) || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Assignment-letter mutation (upload/delete) on an appointment.
     *
     * Assignment letters belong to the administrative workflow. Registered
     * Visitors, Front Office, and Staff may download visible letters, but never mutate them.
     */
    public function canManageLetter(User $user, Appointment $appointment): bool
    {
        // Registered Visitors and Front Office never manage assignment letters.
        if ($user->hasRole('Registered Visitor') || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        // Staff are isolated to their own assigned appointments.
        if ($this->isStaffPortalUser($user)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Upload an initial assignment letter when not yet present.
     * Front Office may upload a follow-up letter if missing, without granting replace or delete rights.
     */
    public function uploadLetter(User $user, Appointment $appointment): bool
    {
        if ($this->canManageLetter($user, $appointment)) {
            return true;
        }

        if ($user->hasPermissionTo(PermissionName::APPOINTMENTS_LETTER_UPLOAD->value)) {
            return $appointment->assignmentLetter === null;
        }

        return false;
    }

    public function dispose(User $user, Appointment $appointment): bool
    {
        // PIC changes must use the official assignment workflow for every role.
        return false;
    }

    /**
     * Appointment response workflow (approve/reject).
     *
     * Decision authority rests with the assigned Staff or Administrator.
     * Front Office does not approve or reject appointments.
     */
    public function review(User $user, Appointment $appointment): bool
    {
        // Staff are isolated to their own assigned appointments
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $appointment);
        }

        // Front Office cannot review (approve/reject) appointments
        if ($user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        if ($this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return $this->isAssignedLeadershipSecretary($user, $appointment)
                && $user->hasAnyPermission([
                    PermissionName::LeadershipCorrespondenceVerify->value,
                    PermissionName::LeadershipCorrespondenceApprove->value,
                    PermissionName::LeadershipCorrespondenceReject->value,
                ]);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Determine whether the user may reschedule an appointment.
     * Decision authority rests with the assigned Staff or Administrator.
     */
    public function reschedule(User $user, Appointment $appointment): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $appointment);
        }

        // Front Office cannot reschedule appointments
        if ($user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        if ($this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return $this->isAssignedLeadershipSecretary($user, $appointment)
                && $user->hasAnyPermission([
                    PermissionName::LeadershipCorrespondenceVerify->value,
                    PermissionName::LeadershipCorrespondenceApprove->value,
                ]);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_RESCHEDULE->value);
    }

    /**
     * Start the appointment meeting.
     * Decision authority rests with the assigned Staff or Administrator.
     */
    public function start(User $user, Appointment $appointment): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $appointment);
        }

        if ($user->hasRole(RoleName::FRONT_OFFICE->value) || $user->hasRole('Registered Visitor')) {
            return false;
        }

        if ($this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return $this->isAssignedLeadershipSecretary($user, $appointment)
                && $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceComplete->value);
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Complete the appointment meeting.
     */
    public function complete(User $user, Appointment $appointment): bool
    {
        if ($user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            return false;
        }

        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $appointment);
        }

        if ($this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return $this->isAssignedLeadershipSecretary($user, $appointment)
                && $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceComplete->value);
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    public function assign(User $user, Appointment $appointment): bool
    {
        return ! $user->hasRole(RoleName::REGISTERED_VISITOR->value)
            && ! $this->isStaffPortalUser($user)
            && (
                $user->hasPermissionTo(PermissionName::APPOINTMENTS_ASSIGN->value)
                || $user->hasPermissionTo(PermissionName::APPOINTMENTS_ASSIGNMENT_MANAGE->value)
            );
    }

    public function viewAssignmentHistory(User $user, Appointment $appointment): bool
    {
        return ! $user->hasRole(RoleName::REGISTERED_VISITOR->value)
            && $this->view($user, $appointment)
            && $user->hasPermissionTo(PermissionName::ASSIGNMENT_HISTORY_VIEW->value);
    }

    public function recordResult(User $user, Appointment $appointment): bool
    {
        if ($appointment->status !== 'Completed' || $user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            return false;
        }

        if ($this->isStaffPortalUser($user)) {
            return $this->isStaffOwner($user, $appointment);
        }

        if ($this->isLeadershipSecretaryForAppointment($user, $appointment)) {
            return $this->isAssignedLeadershipSecretary($user, $appointment)
                && $user->hasPermissionTo(PermissionName::LeadershipCorrespondenceComplete->value);
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * No-show can be marked by Administrator and Front Office as an operational action.
     */
    public function markNoShow(User $user, Appointment $appointment): bool
    {
        if ($this->isStaffPortalUser($user)) {
            return false;
        }

        return $user->hasRole(RoleName::ADMINISTRATOR->value)
            || $user->hasRole(RoleName::FRONT_OFFICE->value)
            || $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Appointment $appointment): bool
    {
        if ($user->hasRole('Registered Visitor')) {
            return $appointment->visitor->user_id === $user->id
                && $appointment->status === 'Pending';
        }

        // Staff and Front Office cannot delete appointments
        if ($this->isStaffPortalUser($user) || $user->hasRole(RoleName::FRONT_OFFICE->value)) {
            return false;
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }
}
