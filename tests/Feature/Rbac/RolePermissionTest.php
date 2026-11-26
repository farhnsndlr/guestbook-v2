<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('all required roles are defined and created', function () {
    $expectedRoles = RoleName::values();

    foreach ($expectedRoles as $roleName) {
        expect(Role::where('name', $roleName)->where('guard_name', 'web')->exists())->toBeTrue();
    }

    expect(Role::count())->toBe(count(RoleName::cases()));
});

test('all required permissions are defined and created', function () {
    $expectedPermissions = PermissionName::values();

    foreach ($expectedPermissions as $permissionName) {
        expect(Permission::where('name', $permissionName)->where('guard_name', 'web')->exists())->toBeTrue();
    }

    expect(Permission::count())->toBe(count(PermissionName::cases()));
});

test('administrator has all non leadership correspondence permissions assigned', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    foreach (PermissionName::cases() as $permission) {
        $isExcludedFromAdmin = (str_starts_with($permission->value, 'leadership-correspondence.')
            && $permission !== PermissionName::LeadershipCorrespondenceManage)
            || $permission === PermissionName::SERVICES_OWNERSHIP_OVERRIDE;
        expect($admin->can($permission->value))->toBe(! $isExcludedFromAdmin);
    }
});

test('front office officer has correct permissions and cannot manage system config', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    // Granted permissions
    expect($frontOffice->can(PermissionName::VISITORS_VIEW->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::VISITORS_CREATE->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::VISITORS_EDIT->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::VERIFICATION_VIEW->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::VERIFICATION_VERIFY->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::VISITOR_SERVICE_MANAGE->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::VISITOR_SERVICE_CHECK_IN->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::APPOINTMENTS_VIEW->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::APPOINTMENTS_CREATE->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::FEEDBACK_CREATE->value))->toBeTrue();
    expect($frontOffice->can(PermissionName::DASHBOARD_VIEW->value))->toBeTrue();

    // Forbidden permissions
    expect($frontOffice->can(PermissionName::APPOINTMENTS_REVIEW->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::APPOINTMENTS_RESCHEDULE->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::USERS_CREATE->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::USERS_VIEW->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::USERS_EDIT->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::USERS_DELETE->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::ROLES_MANAGE->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::SETTINGS_MANAGE->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::MASTER_DATA_MANAGE->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::MASTER_DATA_VIEW->value))->toBeFalse();
    expect($frontOffice->can(PermissionName::FEEDBACK_VIEW->value))->toBeFalse();
});

test('staff has correct permissions for reviewing appointments and receiving visitors', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    // Granted permissions
    expect($staff->can(PermissionName::APPOINTMENTS_VIEW->value))->toBeTrue();
    expect($staff->can(PermissionName::APPOINTMENTS_REVIEW->value))->toBeTrue();
    expect($staff->can(PermissionName::APPOINTMENTS_RESCHEDULE->value))->toBeTrue();
    expect($staff->can(PermissionName::VISITORS_VIEW->value))->toBeTrue();
    expect($staff->can(PermissionName::VISITOR_SERVICE_MANAGE->value))->toBeTrue();
    expect($staff->can(PermissionName::FEEDBACK_VIEW->value))->toBeTrue();
    expect($staff->can(PermissionName::DASHBOARD_VIEW->value))->toBeTrue();

    // Forbidden permissions
    expect($staff->can(PermissionName::USERS_CREATE->value))->toBeFalse();
    expect($staff->can(PermissionName::ROLES_MANAGE->value))->toBeFalse();
    expect($staff->can(PermissionName::SETTINGS_MANAGE->value))->toBeFalse();
    expect($staff->can(PermissionName::MASTER_DATA_MANAGE->value))->toBeFalse();
});

test('registered visitor has permissions for appointments and feedback only', function () {
    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    // Granted permissions
    expect($visitor->can(PermissionName::APPOINTMENTS_CREATE->value))->toBeTrue();
    expect($visitor->can(PermissionName::APPOINTMENTS_VIEW->value))->toBeTrue();
    expect($visitor->can(PermissionName::APPOINTMENTS_CANCEL->value))->toBeTrue();
    expect($visitor->can(PermissionName::FEEDBACK_CREATE->value))->toBeTrue();
    expect($visitor->can(PermissionName::FEEDBACK_VIEW->value))->toBeTrue();
    expect($visitor->can(PermissionName::DASHBOARD_VIEW->value))->toBeTrue();

    // Forbidden permissions
    expect($visitor->can(PermissionName::USERS_VIEW->value))->toBeFalse();
    expect($visitor->can(PermissionName::ROLES_VIEW->value))->toBeFalse();
    expect($visitor->can(PermissionName::MASTER_DATA_VIEW->value))->toBeFalse();
    expect($visitor->can(PermissionName::VERIFICATION_VERIFY->value))->toBeFalse();
});
