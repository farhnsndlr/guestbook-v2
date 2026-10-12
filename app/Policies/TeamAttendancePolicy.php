<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\TeamAttendance;
use App\Models\User;

class TeamAttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::TeamAttendancesView->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::TeamAttendancesManage->value);
    }

    public function recordDate(User $user, string $date): bool
    {
        return $this->create($user) && ($user->hasRole(RoleName::ADMINISTRATOR->value)
            || $date === now('Asia/Jakarta')->toDateString());
    }

    public function update(User $user, TeamAttendance $attendance): bool
    {
        return $this->recordDate($user, $attendance->attendance_date->toDateString());
    }

    public function export(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::TeamAttendancesExport->value);
    }
}
