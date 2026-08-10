<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users are redirected from protected routes', function () {
    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice when accessing verified routes', function () {
    $user = User::factory()->unverified()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertRedirect(route('verification.notice'));
});

test('verified users can access the dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
});

test('user roles correctly identify role assignments', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    expect($admin->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();
    expect($frontOffice->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
    expect($staff->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($management->hasRole(RoleName::MANAGEMENT->value))->toBeTrue();
    expect($visitor->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
});
