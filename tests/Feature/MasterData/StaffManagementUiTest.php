<?php

use App\Enums\RoleName;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->adminRole = RoleName::ADMINISTRATOR->value;
    $this->frontOfficeRole = RoleName::FRONT_OFFICE->value;
    $this->staffRole = RoleName::STAFF->value;
});

test('administrator can view staff list with 200 and summary metrics', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $position = Position::factory()->create(['name' => 'Pranata Komputer']);
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'name' => 'Budi Santoso',
        'email' => 'budi@ditdaya.kemdiktisaintek.go.id',
    ]);

    $response = $this->actingAs($admin)->get('/staff');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data')
        ->has('summary', fn (Assert $s) => $s
            ->has('total_staff')
            ->has('active_staff')
            ->has('connected_accounts')
            ->has('total_teams')
        )
    );
});

test('front office cannot access staff management and gets 403', function () {
    $fo = User::factory()->create();
    $fo->assignRole($this->frontOfficeRole);

    $response = $this->actingAs($fo)->get('/staff');

    $response->assertForbidden();
});

test('staff without user account shows user email null and calendar_ready false if email invalid', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => null,
        'email' => 'not-an-email',
    ]);

    $response = $this->actingAs($admin)->get('/staff');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('staff.data.0.has_user', false)
        ->where('staff.data.0.user', null)
        ->where('staff.data.0.calendar_ready', false)
    );
});

test('staff with google oauth connected shows user email and calendar_ready true', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $position = Position::factory()->create();
    $linkedUser = User::factory()->create(['email' => 'linked@ditdaya.kemdiktisaintek.go.id']);
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => $linkedUser->id,
        'email' => 'staff@ditdaya.kemdiktisaintek.go.id',
    ]);

    $response = $this->actingAs($admin)->get('/staff');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('staff.data.0.has_user', true)
        ->where('staff.data.0.user.email', 'linked@ditdaya.kemdiktisaintek.go.id')
        ->where('staff.data.0.calendar_ready', true)
    );
});

test('staff with active team membership has teams and services eager loaded without crash', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $position = Position::factory()->create();
    $staff = Staff::factory()->create(['position_id' => $position->id]);

    $team = Team::factory()->create([
        'code' => 'SEKPRI',
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);

    $service = Service::factory()->create([
        'code' => 'SRV-TEST',
        'name' => 'Layanan Uji Coba '.uniqid(),
        'is_active' => true,
    ]);

    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $response = $this->actingAs($admin)->get('/staff');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->has('staff.data.0.active_teams', 1)
        ->where('staff.data.0.active_teams.0.code', 'SEKPRI')
        ->where('staff.data.0.active_teams.0.services.0.code', 'SRV-TEST')
    );
});

test('staff without team membership does not crash', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
    ]);

    $response = $this->actingAs($admin)->get('/staff');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('staff.data.0.active_teams', [])
    );
});
