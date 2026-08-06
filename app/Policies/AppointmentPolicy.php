<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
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
        // Registered visitors can only update their own appointments
        if ($user->hasRole('Registered Visitor')) {
            return $appointment->visitor->user_id === $user->id;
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

        return $user->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value);
    }
}
