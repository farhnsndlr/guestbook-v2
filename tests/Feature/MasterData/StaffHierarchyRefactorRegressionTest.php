<?php

use App\Enums\RoleName;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\RbacService;
use App\Services\StaffService;
use Database\Seeders\PositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);
});

test('position Sekretaris Pimpinan tersedia', function () {
    $this->seed(PositionSeeder::class);

    $position = Position::where('name', 'Sekretaris Pimpinan')->first();

    expect($position)->not->toBeNull();
    expect($position->is_active)->toBeTrue();
});

test('staff tidak lagi memakai staff_service untuk assignment', function () {
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'is_active' => true,
    ]);

    $team = Team::factory()->create([
        'code' => 'TIM-A',
        'name' => 'Tim Kerja A',
        'is_active' => true,
    ]);
    $service = Service::factory()->create([
        'code' => 'SRV-A',
        'name' => 'Layanan A',
        'is_active' => true,
    ]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    // Admin updates staff assigning team_ids
    $response = $this->actingAs($this->admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => $staff->name,
        'email' => $staff->email,
        'is_active' => true,
        'team_ids' => [$team->id],
    ]);

    $response->assertRedirect(route('staff.index'));

    // Check staff_service table is NOT populated
    expect(DB::table('staff_service')->where('staff_id', $staff->id)->count())->toBe(0);

    // Source of truth is team_memberships and team_service
    expect($staff->fresh()->activeTeams)->toHaveCount(1);
    expect($staff->fresh()->activeTeams->first()->id)->toBe($team->id);
    expect($staff->fresh()->activeTeams->first()->activeServices->pluck('code')->all())->toContain('SRV-A');
});

test('staff anggota SEKPRI otomatis melihat layanan Korespondensi Pimpinan', function () {
    $position = Position::firstOrCreate(['name' => 'Sekretaris Pimpinan'], ['description' => 'Sekretaris Pimpinan', 'is_active' => true]);
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'is_active' => true,
    ]);

    $sekpriTeam = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        ['name' => 'Sekretariat Pimpinan', 'is_active' => true],
    );

    $korpriService = Service::where('name', 'Korespondensi Pimpinan')->first();
    if (! $korpriService) {
        $korpriService = Service::factory()->create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'is_active' => true,
        ]);
    }

    if (! $sekpriTeam->services()->whereKey($korpriService->id)->exists()) {
        $sekpriTeam->services()->attach($korpriService->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    }

    if (! $sekpriTeam->staff()->whereKey($staff->id)->exists()) {
        $sekpriTeam->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    }

    $response = $this->actingAs($this->admin)->get(route('staff.index', ['search' => $staff->name]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 1)
        ->where('staff.data.0.teams.0.code', 'SEKPRI')
        ->where('staff.data.0.teams.0.services.0.code', $korpriService->code)
        ->where('staff.data.0.teams.0.services.0.name', 'Korespondensi Pimpinan')
    );
});

test('perubahan team membership mengubah daftar layanan pegawai', function () {
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'is_active' => true,
    ]);

    $teamA = Team::factory()->create(['code' => 'TEAM-A', 'name' => 'Team A', 'is_active' => true]);
    $serviceA = Service::factory()->create(['code' => 'SRV-A', 'name' => 'Layanan Alpha', 'is_active' => true]);
    $teamA->services()->attach($serviceA->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $teamB = Team::factory()->create(['code' => 'TEAM-B', 'name' => 'Team B', 'is_active' => true]);
    $serviceB = Service::factory()->create(['code' => 'SRV-B', 'name' => 'Layanan Beta', 'is_active' => true]);
    $teamB->services()->attach($serviceB->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    // Initial assignment to Team A
    $this->actingAs($this->admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => $staff->name,
        'email' => $staff->email,
        'is_active' => true,
        'team_ids' => [$teamA->id],
    ])->assertRedirect(route('staff.index'));

    $freshStaff = app(StaffService::class)->list(['search' => $staff->name])->first();
    expect($freshStaff->activeTeams)->toHaveCount(1);
    expect($freshStaff->activeTeams->first()->activeServices->pluck('code')->all())->toBe(['SRV-A']);

    // Change membership to Team B
    $this->actingAs($this->admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => $staff->name,
        'email' => $staff->email,
        'is_active' => true,
        'team_ids' => [$teamB->id],
    ])->assertRedirect(route('staff.index'));

    $freshStaff2 = app(StaffService::class)->list(['search' => $staff->name])->first();
    expect($freshStaff2->activeTeams)->toHaveCount(1);
    expect($freshStaff2->activeTeams->first()->activeServices->pluck('code')->all())->toBe(['SRV-B']);
});

test('menghapus satu membership tidak menghapus membership tim lain', function () {
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'is_active' => true,
    ]);

    $team1 = Team::factory()->create(['code' => 'TEAM-1', 'name' => 'Tim 1', 'is_active' => true]);
    $team2 = Team::factory()->create(['code' => 'TEAM-2', 'name' => 'Tim 2', 'is_active' => true]);

    $team1->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team2->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    expect($staff->fresh()->activeTeams)->toHaveCount(2);

    // Deactivate only team1
    $response = $this->actingAs($this->admin)->delete(route('staff.teams.remove', [$staff, $team1]));
    $response->assertRedirect();
    $response->assertSessionHas('success');

    $activeTeams = $staff->fresh()->activeTeams;
    expect($activeTeams)->toHaveCount(1);
    expect($activeTeams->first()->id)->toBe($team2->id);
});

test('pegawai tanpa tim tidak mendapatkan layanan operasional', function () {
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($this->admin)->get(route('staff.index', ['search' => $staff->name]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 1)
        ->where('staff.data.0.teams', [])
        ->where('staff.data.0.active_teams', [])
    );
});
