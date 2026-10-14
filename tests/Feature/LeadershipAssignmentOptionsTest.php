<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->sekpri = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        [
            'name' => 'Sekretariat Pimpinan',
            'is_active' => true,
        ]
    );

    $this->leadershipService = Service::updateOrCreate(
        ['code' => 'KORESPONDENSI-PIMPINAN'],
        [
            'name' => 'Korespondensi Pimpinan',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]
    );
    $this->leadershipService->teams()->syncWithoutDetaching([
        $this->sekpri->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);
});

test('sekretariat pimpinan options berhasil dimuat with HTTP 200', function () {
    $secretaryUser = User::factory()->create();
    $secretaryUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $secretaryStaff = Staff::factory()->create([
        'user_id' => $secretaryUser->id,
        'name' => 'Anis Apriliawati',
        'is_active' => true,
    ]);

    $this->sekpri->staff()->attach($secretaryStaff->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $secretaryStaff->services()->syncWithoutDetaching([$this->leadershipService->id]);

    $visit = Visit::factory()->create([
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpri->id,
    ]);

    $response = $this->actingAs($this->admin)->getJson(route('visits.assignment-options', $visit));

    $response->assertOk();
    $data = $response->json();

    expect($data)->toBeArray()
        ->and($data['teams'])->toHaveCount(1)
        ->and($data['teams'][0]['code'])->toBe('SEKPRI')
        ->and($data['teams'][0]['name'])->toBe('Sekretariat Pimpinan')
        ->and($data['teams'][0]['staff'])->toHaveCount(1)
        ->and($data['teams'][0]['staff'][0]['name'])->toBe('Anis Apriliawati')
        ->and($data['owner_team']['code'])->toBe('SEKPRI');
});

test('non leadership service tetap menampilkan semua opsi normal', function () {
    $regularTeam = Team::factory()->create([
        'code' => 'TEKNO',
        'name' => 'Tim Teknologi',
        'is_active' => true,
    ]);

    TeamAttendance::factory()->create([
        'team_id' => $regularTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $regularService = Service::factory()->create([
        'name' => 'Layanan Konsultasi Tekno',
        'workflow_type' => ServiceWorkflowType::General,
        'is_active' => true,
    ]);
    $regularService->teams()->syncWithoutDetaching([
        $regularTeam->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);

    $staffUser = User::factory()->create();
    $staff = Staff::factory()->create([
        'user_id' => $staffUser->id,
        'name' => 'Budi Operator',
        'is_active' => true,
    ]);
    $regularTeam->staff()->attach($staff->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $staff->services()->syncWithoutDetaching([$regularService->id]);

    $visit = Visit::factory()->create([
        'service_id' => $regularService->id,
        'team_id' => $regularTeam->id,
    ]);

    $response = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));

    $response->assertOk();
    $data = $response->json();

    expect($data)->toBeArray()
        ->and(collect($data['teams'])->pluck('code'))->toContain('TEKNO');
});

test('leadership service tanpa staff SEKPRI tidak crash dan return HTTP 200 dengan staff array kosong', function () {
    $visit = Visit::factory()->create([
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpri->id,
    ]);

    $response = $this->actingAs($this->admin)->getJson(route('visits.assignment-options', $visit));

    $response->assertOk();
    $data = $response->json();

    expect($data)->toBeArray()
        ->and($data['teams'])->toHaveCount(1)
        ->and($data['teams'][0]['code'])->toBe('SEKPRI')
        ->and($data['teams'][0]['staff'])->toBeArray()
        ->and($data['teams'][0]['staff'])->toBeEmpty();
});

test('user tanpa permission assignment tetap 403', function () {
    $regularUser = User::factory()->create();
    // No role or permission assigned

    $visit = Visit::factory()->create([
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpri->id,
    ]);

    $response = $this->actingAs($regularUser)->getJson(route('visits.assignment-options', $visit));

    $response->assertForbidden();
});
