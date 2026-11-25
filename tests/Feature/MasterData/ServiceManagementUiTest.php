<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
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
});

test('administrator can view services list with 200 and summary metrics', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $service = Service::factory()->create([
        'code' => 'SRV-TEST',
        'queue_prefix' => 'T',
        'name' => 'Layanan Uji Komprehensif',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->get('/services');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('services/index')
        ->has('services.data')
        ->has('summary', fn (Assert $s) => $s
            ->has('total_services')
            ->has('active_services')
            ->has('services_with_owner')
            ->has('total_owner_teams')
        )
    );
});

test('front office cannot access service management and gets 403', function () {
    $fo = User::factory()->create();
    $fo->assignRole($this->frontOfficeRole);

    $response = $this->actingAs($fo)->get('/services');

    $response->assertForbidden();
});

test('service with owner team displays owner team and staff preview', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $team = Team::factory()->create([
        'code' => 'KOMP',
        'name' => 'Tim Kompetensi',
        'is_active' => true,
    ]);

    $staff = Staff::factory()->create(['is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $service = Service::factory()->create([
        'code' => 'SRV-OWNER',
        'queue_prefix' => 'O',
        'name' => 'Layanan Bersama Tim',
        'owner_team_id' => $team->id,
        'is_active' => true,
    ]);
    $service->teams()->attach($team->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $response = $this->actingAs($admin)->get('/services?search=SRV-OWNER');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('services.data.0.owner_team.code', 'KOMP')
        ->where('services.data.0.owner_team.staff_count', 1)
        ->has('services.data.0.owner_team.staff', 1)
        ->has('services.data.0.supporting_teams', 1)
        ->where('services.data.0.supporting_teams.0.code', 'KOMP')
    );
});

test('service without owner team does not crash and shows null owner', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $service = Service::factory()->create([
        'code' => 'SRV-SOLO',
        'queue_prefix' => 'L',
        'name' => 'Layanan Tanpa Tim',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->get('/services');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('services.data.0.owner_team', null)
    );
});

test('leadership service preserves SEKPRI owner and leadership flag', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $team = Team::firstOrCreate(['code' => 'SEKPRI'], [
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);

    $service = Service::query()->where('code', 'KORESPONDENSI-PIMPINAN')->first()
        ?? Service::factory()->create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'queue_prefix' => 'S',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'owner_team_id' => $team->id,
            'is_active' => true,
        ]);

    $service->forceFill(['owner_team_id' => $team->id])->save();
    $service->teams()->syncWithoutDetaching([$team->id => ['id' => (string) Str::uuid(), 'is_active' => true]]);

    $response = $this->actingAs($admin)->get('/services?search=KORESPONDENSI-PIMPINAN');

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('services.data.0.is_leadership', true)
        ->where('services.data.0.owner_team.code', 'SEKPRI')
    );
});

test('queue prefix preserves uppercase format and rejects invalid symbols', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    // Valid create with lowercase input should normalize to uppercase
    $response = $this->actingAs($admin)->post('/services', [
        'code' => 'SRV-NORM',
        'name' => 'Layanan Normalisasi',
        'queue_prefix' => 'ab',
        'workflow_type' => 'general',
        'default_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $response->assertRedirect('/services');
    $service = Service::where('code', 'SRV-NORM')->first();
    expect($service->queue_prefix)->toBe('AB');

    // Invalid queue prefix with number or symbol should fail validation
    $failResponse = $this->actingAs($admin)->post('/services', [
        'code' => 'SRV-FAIL',
        'name' => 'Layanan Gagal Prefix',
        'queue_prefix' => '12#',
        'workflow_type' => 'general',
        'default_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $failResponse->assertSessionHasErrors('queue_prefix');
});

test('service show loads activeTeams without lazy loading violation in strict mode', function () {
    $admin = User::factory()->create();
    $admin->assignRole($this->adminRole);

    $team = Team::factory()->create([
        'code' => 'TIM1',
        'name' => 'Tim Pengelola Satu',
        'is_active' => true,
    ]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $service = Service::factory()->create([
        'code' => 'SRV-SHOW',
        'queue_prefix' => 'W',
        'name' => 'Layanan Detail Test',
        'is_active' => true,
    ]);
    $service->teams()->attach($team->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $response = $this->actingAs($admin)->get("/services/{$service->id}");

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('services/show')
        ->where('service.code', 'SRV-SHOW')
        ->has('service.active_teams', 1)
        ->has('service.active_teams.0.active_staff', 1)
    );
});
