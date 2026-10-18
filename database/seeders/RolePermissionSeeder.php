<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $map = [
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

            RoleName::REGISTERED_VISITOR->value => [
                PermissionName::APPOINTMENTS_CREATE,
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::APPOINTMENTS_CANCEL,
                PermissionName::FEEDBACK_CREATE,
                PermissionName::FEEDBACK_VIEW,
                PermissionName::DASHBOARD_VIEW,
            ],
        ];

        foreach ($map as $roleName => $permissionEnums) {
            $role = Role::findOrCreate($roleName, 'web');
            $permissionNames = array_map(fn (PermissionName $p) => $p->value, $permissionEnums);
            $role->syncPermissions($permissionNames);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
