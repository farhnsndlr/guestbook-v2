<?php

use App\Enums\RoleName;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('home page shares existing walk-in service status for modal priority', function () {
    ServiceHour::query()->delete();

    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('isClosed', true)
        ->where('closedReason', fn (string $reason) => str_contains($reason, 'tidak beroperasi'))
        ->has('closedMessage')
        ->where('scheduleSummary', 'Layanan saat ini tidak aktif')
    );
});

test('unauthenticated user visiting home page has no auth user and janji-temu redirects to login', function () {
    $response = $this->get(route('home'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('auth.user', null)
    );

    $janjiTemuResponse = $this->get('/janji-temu');
    $janjiTemuResponse->assertRedirect('/login');
});

test('authenticated administrator on home page is redirected to admin dashboard on login route or janji-temu', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('home'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('auth.user.id', $admin->id)
    );

    $loginResponse = $this->actingAs($admin)->get('/login');
    $loginResponse->assertRedirect('/dashboard');

    $janjiTemuResponse = $this->actingAs($admin)->get('/janji-temu');
    $janjiTemuResponse->assertRedirect('/dashboard');

    $dashboardResponse = $this->actingAs($admin)->get('/dashboard');
    $dashboardResponse->assertOk();
    $dashboardResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('layout_variant', 'admin')
    );
});

test('authenticated front office on home page is redirected to front office dashboard on login route or janji-temu', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($fo)->get(route('home'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('auth.user.id', $fo->id)
    );

    $loginResponse = $this->actingAs($fo)->get('/login');
    $loginResponse->assertRedirect('/dashboard');

    $janjiTemuResponse = $this->actingAs($fo)->get('/janji-temu');
    $janjiTemuResponse->assertRedirect('/dashboard');

    $dashboardResponse = $this->actingAs($fo)->get('/dashboard');
    $dashboardResponse->assertOk();
    $dashboardResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('layout_variant', 'front_office')
    );
});

test('authenticated staff on home page is redirected to staff dashboard on login route or janji-temu', function () {
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    Staff::factory()->create(['user_id' => $staffUser->id]);

    $response = $this->actingAs($staffUser)->get(route('home'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('auth.user.id', $staffUser->id)
    );

    $loginResponse = $this->actingAs($staffUser)->get('/login');
    $loginResponse->assertRedirect('/dashboard');

    $janjiTemuResponse = $this->actingAs($staffUser)->get('/janji-temu');
    $janjiTemuResponse->assertRedirect('/dashboard');

    $dashboardResponse = $this->actingAs($staffUser)->get('/dashboard');
    $dashboardResponse->assertOk();
    $dashboardResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('layout_variant', 'staff')
    );
});

test('authenticated registered visitor on home page is redirected to visitor dashboard on login route', function () {
    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'identification_type' => 'NIK',
        'identification_number' => '1234567890123456',
        'phone' => '081234567890',
        'gender' => 'L',
        'address' => 'Jl. Merdeka No. 1',
        'institution_name' => 'Universitas Indonesia',
    ]);

    $response = $this->actingAs($visitorUser)->get(route('home'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('auth.user.id', $visitorUser->id)
    );

    $loginResponse = $this->actingAs($visitorUser)->get('/login');
    $loginResponse->assertRedirect('/dashboard');

    $dashboardResponse = $this->actingAs($visitorUser)->get('/dashboard');
    $dashboardResponse->assertOk();
    $dashboardResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/visitor')
    );
});

test('authenticated leadership secretary on home page is redirected to correspondences on login route or janji-temu', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $response = $this->actingAs($secretary)->get(route('home'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/home')
        ->where('auth.user.id', $secretary->id)
    );

    $loginResponse = $this->actingAs($secretary)->get('/login');
    $loginResponse->assertRedirect(route('leadership-correspondences.index'));

    $janjiTemuResponse = $this->actingAs($secretary)->get('/janji-temu');
    $janjiTemuResponse->assertRedirect(route('leadership-correspondences.index'));

    $landingResponse = $this->actingAs($secretary)->get(route('leadership-correspondences.index'));
    $landingResponse->assertOk();
    $landingResponse->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/index')
        ->where('layout_variant', 'secretary')
    );

    $dashboardResponse = $this->actingAs($secretary)->get('/dashboard');
    $dashboardResponse->assertForbidden();
});
