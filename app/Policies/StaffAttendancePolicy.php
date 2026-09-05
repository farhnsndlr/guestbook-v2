<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\StaffAttendance;
use App\Models\User;

class StaffAttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, StaffAttendance $staffAttendance): bool
    {
        return $this->canManage($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, StaffAttendance $staffAttendance): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, StaffAttendance $staffAttendance): bool
    {
        return false;
    }

    private function canManage(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::ADMINISTRATOR->value,
            RoleName::FRONT_OFFICE->value,
        ]);
    }
}
