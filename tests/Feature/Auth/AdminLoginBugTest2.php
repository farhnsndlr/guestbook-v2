<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('admin hitting /janji-temu redirects to dashboard', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get('/janji-temu');
    $response->assertRedirect('/dashboard');
});

test('staff hitting /janji-temu redirects to dashboard', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $response = $this->actingAs($staff)->get('/janji-temu');
    $response->assertRedirect('/dashboard');
});

test('front office hitting /janji-temu redirects to dashboard', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($fo)->get('/janji-temu');
    $response->assertRedirect('/dashboard');
});

test('leadership secretary hitting /janji-temu redirects to leadership correspondences', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $response = $this->actingAs($secretary)->get('/janji-temu');
    $response->assertRedirect(route('leadership-correspondences.index'));
});
