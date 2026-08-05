<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('administrator can perform all user policy actions', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $targetUser = User::factory()->create();

    expect($admin->can('viewAny', User::class))->toBeTrue();
    expect($admin->can('view', $targetUser))->toBeTrue();
    expect($admin->can('create', User::class))->toBeTrue();
    expect($admin->can('update', $targetUser))->toBeTrue();
    expect($admin->can('delete', $targetUser))->toBeTrue();
});

test('user can view and update their own profile but not other users without permission', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);

    $otherUser = User::factory()->create();

    // Can view and update own profile
    expect($user->can('view', $user))->toBeTrue();
    expect($user->can('update', $user))->toBeTrue();

    // Cannot view any, create, or update other users
    expect($user->can('viewAny', User::class))->toBeFalse();
    expect($user->can('view', $otherUser))->toBeFalse();
    expect($user->can('create', User::class))->toBeFalse();
    expect($user->can('update', $otherUser))->toBeFalse();
    expect($user->can('delete', $otherUser))->toBeFalse();
});

test('user with user management permissions can manage users', function () {
    $staffWithPermission = User::factory()->create();
    $staffWithPermission->givePermissionTo(PermissionName::USERS_VIEW->value);
    $staffWithPermission->givePermissionTo(PermissionName::USERS_CREATE->value);
    $staffWithPermission->givePermissionTo(PermissionName::USERS_EDIT->value);

    $targetUser = User::factory()->create();

    expect($staffWithPermission->can('viewAny', User::class))->toBeTrue();
    expect($staffWithPermission->can('view', $targetUser))->toBeTrue();
    expect($staffWithPermission->can('create', User::class))->toBeTrue();
    expect($staffWithPermission->can('update', $targetUser))->toBeTrue();
    expect($staffWithPermission->can('delete', $targetUser))->toBeFalse();
});
