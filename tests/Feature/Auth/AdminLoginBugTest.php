<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('admin login ignores restricted intended URL /janji-temu', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->withSession(['url.intended' => url('/janji-temu')]);

    $response = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);

    $response->assertRedirect('/dashboard');
});
