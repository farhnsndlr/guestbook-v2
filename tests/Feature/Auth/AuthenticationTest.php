<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('registered visitor can logout from visitor dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $this->assertAuthenticatedAs($user);

    $response = $this->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    $throttleKey = Str::transliterate(Str::lower($user->email).'|127.0.0.1');

    for ($i = 0; $i < 6; $i++) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ], [
        'Accept' => 'application/json',
    ]);

    $response->assertTooManyRequests();
});

test('administrator login redirects to dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/dashboard');
});

test('administrator login discards stale visitor appointment intended url', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->get('/janji-temu');

    $response->assertRedirect(route('login'));
    $this->assertSame(url('/janji-temu'), session('url.intended'));

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/dashboard');
    $response->assertSessionMissing('url.intended');

    $this->get('/janji-temu')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();
});

test('front office login redirects to dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/dashboard');
});

test('staff login redirects to dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/dashboard');
});

test('registered visitor login redirects to dashboard and receives visitor dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/dashboard');

    // Follow redirect
    $response = $this->get('/dashboard');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('dashboard/visitor'));
});

test('registered visitor login redirects to visitor dashboard instead of janji-temu', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this->get('/janji-temu');

    $response->assertRedirect(route('login'));
    $this->assertSame(url('/janji-temu'), session('url.intended'));

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('dashboard/visitor'));
});

test('intended url survives authentication', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    // Hit a protected route as guest
    $response = $this->get('/visitors');

    // Ensure we get redirected to login
    $response->assertRedirect(route('login'));

    // Check that intended URL is in the session
    $this->assertEquals(url('/visitors'), session('url.intended'));

    // Authenticate
    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    // Ensure we are redirected to the intended URL
    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(url('/visitors'));
});

test('sekretaris pimpinan login redirects to leadership correspondences landing page without 403', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $response = $this->post(route('login.store'), [
        'email' => $secretary->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($secretary);
    $response->assertRedirect(route('leadership-correspondences.index'));

    $landingResponse = $this->get(route('leadership-correspondences.index'));
    $landingResponse->assertOk();
    $landingResponse->assertInertia(fn ($page) => $page
        ->component('leadership-correspondences/index')
        ->where('layout_variant', 'secretary')
    );

    // Ensure secretary is forbidden from operational dashboard
    $dashboardResponse = $this->get('/dashboard');
    $dashboardResponse->assertForbidden();
});

test('sekretaris pimpinan login discards stale intended url to keep secretary on correspondences page', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->withSession(['url.intended' => url('/janji-temu')]);

    $response = $this->post(route('login.store'), [
        'email' => $secretary->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($secretary);
    $response->assertRedirect(route('leadership-correspondences.index'));
    $response->assertSessionMissing('url.intended');
});
