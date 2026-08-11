<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    /**
     * Staff may only access appointments assigned to their own Staff profile.
     * A Staff user without a linked Staff record is denied (never global).
     */
    protected function isStaffOwner(User $user, Appointment $appointment): bool
    {
        if (! $user->hasRole(RoleName::STAFF->value)) {
            return false;
        }

        $staff = $user->staff;

        return $staff !== null && $staff->id === $appointment->staff_id;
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
            return $appointment->visitor->user_id === $user->id;
        }

        // Staff are isolated to their own assigned appointments
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $appointment);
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

        // Staff are isolated to their own assigned appointments
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $appointment);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Cancellation of an appointment.
     *
     * Registered Visitors may cancel their own Pending/Approved appointment
     * (owner-based, mirroring the previous update()-driven cancel gate). Staff
     * remain isolated to their own assigned appointments; other roles need the
     * review permission.
     */
    public function cancel(User $user, Appointment $appointment): bool
    {
        if ($user->hasRole('Registered Visitor')) {
            return $appointment->visitor->user_id === $user->id
                && in_array($appointment->status, ['Pending', 'Approved'], true);
        }

        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $appointment);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Assignment-letter mutation (upload/delete) on an appointment.
     *
     * Assignment letters belong to the administrative workflow: Administrator,
     * Front Office, Staff owner, and Management may manage them. Registered
     * Visitors may only download (view) their own letter, never mutate it.
     */
    public function canManageLetter(User $user, Appointment $appointment): bool
    {
        // Registered Visitors never manage assignment letters.
        if ($user->hasRole('Registered Visitor')) {
            return false;
        }

        // Staff are isolated to their own assigned appointments.
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $appointment);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }

    /**
     * Administrative workflow review (approve/reject/reschedule/no-show).
     *
     * Only users holding the APPOINTMENTS_REVIEW permission may run these
     * actions. Registered Visitors never hold it, so owner status alone does
     * NOT grant administrative workflow authorization. Staff remain isolated
     * to their own assigned appointments.
     */
    public function review(User $user, Appointment $appointment): bool
    {
        // Staff are isolated to their own assigned appointments
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $appointment);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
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

        // Staff are isolated to their own assigned appointments
        if ($user->hasRole(RoleName::STAFF->value)) {
            return $this->isStaffOwner($user, $appointment);
        }

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }
}
