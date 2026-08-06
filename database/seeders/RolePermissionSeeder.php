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
            RoleName::ADMINISTRATOR->value => PermissionName::cases(),

            RoleName::FRONT_OFFICE->value => [
                PermissionName::VISITORS_VIEW,
                PermissionName::VISITORS_CREATE,
                PermissionName::VISITORS_EDIT,
                PermissionName::VERIFICATION_VIEW,
                PermissionName::VERIFICATION_VERIFY,
                PermissionName::VISITOR_SERVICE_MANAGE,
                PermissionName::VISITOR_SERVICE_CHECK_IN,
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::APPOINTMENTS_CREATE,
                PermissionName::FEEDBACK_VIEW,
                PermissionName::FEEDBACK_CREATE,
                PermissionName::DASHBOARD_VIEW,
            ],

            RoleName::STAFF->value => [
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::APPOINTMENTS_REVIEW,
                PermissionName::APPOINTMENTS_RESCHEDULE,
                PermissionName::VISITORS_VIEW,
                PermissionName::VISITOR_SERVICE_MANAGE,
                PermissionName::FEEDBACK_VIEW,
                PermissionName::DASHBOARD_VIEW,
            ],

            RoleName::MANAGEMENT->value => [
                PermissionName::DASHBOARD_VIEW,
                PermissionName::DASHBOARD_MANAGEMENT,
                PermissionName::REPORTS_VIEW,
                PermissionName::REPORTS_EXPORT,
                PermissionName::FEEDBACK_VIEW,
                PermissionName::VISITORS_VIEW,
                PermissionName::APPOINTMENTS_VIEW,
                PermissionName::MASTER_DATA_VIEW,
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
