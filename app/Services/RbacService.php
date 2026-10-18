<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;

class RbacService
{
    /**
     * Get the defined role-to-permission mapping.
     *
     * @return array<string, list<PermissionName>>
     */
    public function getRolePermissionsMap(): array
    {
        return [
            RoleName::ADMINISTRATOR->value => array_values(array_filter(
                PermissionName::cases(),
                fn (PermissionName $permission): bool => (! str_starts_with($permission->value, 'leadership-correspondence.')
                    || $permission === PermissionName::LeadershipCorrespondenceManage)
                    && $permission !== PermissionName::SERVICES_OWNERSHIP_OVERRIDE,
            )),

            RoleName::FRONT_OFFICE->value => [
                PermissionName::SERVICES_STAFF_MAP,
                PermissionName::LeadershipCorrespondenceManage,
                PermissionName::TeamAttendancesView,
                PermissionName::TeamAttendancesManage,
                PermissionName::TeamAttendancesExport,
                PermissionName::VISITORS_VIEW,
                PermissionName::VISITORS_CREATE,
                PermissionName::VISITORS_EDIT,
                PermissionName::VERIFICATION_VIEW,
                PermissionName::VERIFICATION_VERIFY,
                PermissionName::VISITOR_SERVICE_CHECK_IN,
                PermissionName::VISITOR_SERVICE_MANAGE,
                PermissionName::VISITS_ASSIGN,
                PermissionName::APPOINTMENTS_ASSIGN,
                PermissionName::APPOINTMENTS_ASSIGNMENT_MANAGE,
                PermissionName::ASSIGNMENT_HISTORY_VIEW,
                PermissionName::VISITS_LETTER_UPLOAD,
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::APPOINTMENTS_CREATE,
                PermissionName::APPOINTMENTS_LETTER_UPLOAD,
                PermissionName::FEEDBACK_CREATE,
                PermissionName::DASHBOARD_VIEW,
                PermissionName::MONITORING_VIEW,
                PermissionName::SERVICE_HOURS_VIEW,
                PermissionName::SERVICE_HOURS_MANAGE,
                PermissionName::TEAMS_VIEW,
            ],

            RoleName::STAFF->value => [
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::APPOINTMENTS_REVIEW,
                PermissionName::APPOINTMENTS_RESCHEDULE,
                PermissionName::VISITORS_VIEW,
                PermissionName::VISITOR_SERVICE_MANAGE,
                PermissionName::FEEDBACK_VIEW,
                PermissionName::DASHBOARD_VIEW,
                PermissionName::TEAMS_VIEW,
            ],

            RoleName::REGISTERED_VISITOR->value => [
                PermissionName::APPOINTMENTS_CREATE,
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::APPOINTMENTS_CANCEL,
                PermissionName::FEEDBACK_CREATE,
                PermissionName::FEEDBACK_VIEW,
                PermissionName::DASHBOARD_VIEW,
            ],

            RoleName::LEADERSHIP_SECRETARY->value => [
                PermissionName::LeadershipCorrespondenceView,
                PermissionName::LeadershipCorrespondenceVerify,
                PermissionName::LeadershipCorrespondenceApprove,
                PermissionName::LeadershipCorrespondenceReject,
                PermissionName::LeadershipCorrespondenceForward,
                PermissionName::LeadershipCorrespondenceComplete,
                PermissionName::LeadershipCorrespondenceExport,
                PermissionName::LeadershipCorrespondenceManage,
                PermissionName::TeamAttendancesView,
                PermissionName::TeamAttendancesManage,
            ],
        ];
    }

    /**
     * Assign a role by RoleName enum to a user.
     */
    public function assignRole(User $user, RoleName $role): User
    {
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * Check if a user has a specific role by enum.
     */
    public function hasRole(User $user, RoleName $role): bool
    {
        return $user->hasRole($role->value);
    }

    /**
     * Check if a user has a specific permission by enum.
     */
    public function hasPermission(User $user, PermissionName $permission): bool
    {
        return $user->hasPermissionTo($permission->value);
    }

    /**
     * Synchronize and seed all roles, permissions, and their mappings in the database.
     * Convenience method for seeding; delegates to dedicated seeders.
     */
    public function syncRolesAndPermissions(): void
    {
        (new PermissionSeeder)->run();
        (new RoleSeeder)->run();
        (new RolePermissionSeeder)->run();
    }
}
