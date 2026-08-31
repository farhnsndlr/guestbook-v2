<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'test@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->name)->toBe('Test User');
    expect($user->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
});

test('registration fails if email already exists', function () {
    User::factory()->create(['email' => 'existing@example.com']);

    $response = $this->post(route('register.store'), [
        'name' => 'Another User',
        'email' => 'existing@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('registration fails if passwords do not match', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'mismatch@example.com',
        'password' => 'password',
        'password_confirmation' => 'different-password',
    ]);

    $response->assertSessionHasErrors('password');
    $this->assertGuest();
});

test('registration fails if password is less than 8 characters and returns proper Indonesian message', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test-short@example.com',
        'password' => '1234567',
        'password_confirmation' => '1234567',
    ]);

    $response->assertSessionHasErrors([
        'password' => 'Kata sandi minimal 8 karakter.',
    ]);
    $this->assertGuest();
});

test('registration succeeds with exactly 8 character password', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Exact Length User',
        'email' => 'exact8@example.com',
        'password' => '12345678',
        'password_confirmation' => '12345678',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'exact8@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->name)->toBe('Exact Length User');
});

test('registration succeeds with longer valid password', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Long Password User',
        'email' => 'longpassword@example.com',
        'password' => 'MySecureLongPassword2026!',
        'password_confirmation' => 'MySecureLongPassword2026!',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'longpassword@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->name)->toBe('Long Password User');
});
