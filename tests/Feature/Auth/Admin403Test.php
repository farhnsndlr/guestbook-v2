<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('admin login redirects without 403', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // Simulate opening the login page (which normally sets intended if it was a protected route, or nothing)
    $response = $this->get('/login');
    $response->assertOk();

    // Submit credentials
    $response = $this->post('/login', [
        'email' => $admin->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($admin);

    // Laravel fortify login response does redirect()->intended(Fortify::redirects('login'))
    // Fortify config usually defaults 'home' to '/dashboard' or similar.
    $response->assertRedirect('/dashboard');

    // Follow the redirect
    $dashboardResponse = $this->get('/dashboard');
    $dashboardResponse->assertOk();
});

test('admin login with empty session redirects to dashboard', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // Login directly without visiting any page before
    $response = $this->post('/login', [
        'email' => $admin->email,
        'password' => 'password',
    ]);

    $response->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();
});
