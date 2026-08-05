<?php

use App\Enums\UserRoleName;
use App\Models\User;

test('unauthenticated users are redirected from protected routes', function () {
    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice when accessing verified routes', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertRedirect(route('verification.notice'));
});

test('verified users can access the dashboard', function () {
    $user = User::factory()->create(['role' => UserRoleName::GUEST]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
});

test('user role helper methods correctly identify roles', function () {
    $admin = User::factory()->create(['role' => UserRoleName::ADMINISTRATOR]);
    $employee = User::factory()->create(['role' => UserRoleName::EMPLOYEE]);
    $guest = User::factory()->create(['role' => UserRoleName::GUEST]);

    expect($admin->role->isAdministrator())->toBeTrue();
    expect($admin->role->isEmployee())->toBeFalse();
    expect($admin->role->isGuest())->toBeFalse();

    expect($employee->role->isEmployee())->toBeTrue();
    expect($employee->role->isAdministrator())->toBeFalse();
    expect($employee->role->isGuest())->toBeFalse();

    expect($guest->role->isGuest())->toBeTrue();
    expect($guest->role->isAdministrator())->toBeFalse();
    expect($guest->role->isEmployee())->toBeFalse();
});
