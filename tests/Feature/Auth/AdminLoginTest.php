<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('admin login redirects without 403 when session has old intended URL', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // Inject an intended URL simulating an earlier abandoned navigation
    $this->withSession(['url.intended' => url('/admin/non-existent')]);

    $response = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($admin);
    // Since /admin/non-existent is the intended, it should redirect there, but wait, the bug describes Admin getting 403 after login, likely because the intended URL was set to something that returns 403, or the default config('fortify.home') is incorrect.
    $response->assertRedirect(url('/admin/non-existent'));
});
