<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
                PermissionName::FEEDBACK_VIEW,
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
    }

    /**
     * Synchronize and seed all roles, permissions, and their mappings in the database.
     */
    public function syncRolesAndPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            // 1. Create or update all permissions
            foreach (PermissionName::cases() as $permissionEnum) {
                Permission::findOrCreate($permissionEnum->value, 'web');
            }

            // 2. Create or update all roles and assign mapped permissions
            $map = $this->getRolePermissionsMap();

            foreach ($map as $roleName => $permissionEnums) {
                $role = Role::findOrCreate($roleName, 'web');
                $permissionNames = array_map(fn (PermissionName $p) => $p->value, $permissionEnums);
                $role->syncPermissions($permissionNames);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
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
}
