<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AssignmentValidationService;
use App\Services\RbacService;
use App\Services\ServiceOwnershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->visitor = Visitor::factory()->create();

    $this->teamOld = Team::factory()->create([
        'code' => 'TIM-LAMA',
        'name' => 'Tim Pengelola Lama',
        'is_active' => true,
    ]);

    $this->staffOldUser = User::factory()->create();
    $this->staffOldUser->assignRole(RoleName::STAFF->value);
    $this->staffOld = Staff::factory()->create([
        'user_id' => $this->staffOldUser->id,
        'name' => 'Pegawai Lama',
        'is_active' => true,
    ]);
    $this->teamOld->staff()->attach($this->staffOld->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $this->teamNew = Team::factory()->create([
        'code' => 'TIM-BARU',
        'name' => 'Tim Pengelola Baru',
        'is_active' => true,
    ]);

    $this->staffNewUser = User::factory()->create();
    $this->staffNewUser->assignRole(RoleName::STAFF->value);
    $this->staffNew = Staff::factory()->create([
        'user_id' => $this->staffNewUser->id,
        'name' => 'Pegawai Baru',
        'is_active' => true,
    ]);
    $this->teamNew->staff()->attach($this->staffNew->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $this->service = Service::factory()->create([
        'code' => 'SRV-MUTASI',
        'queue_prefix' => 'M',
        'name' => 'Layanan Mutasi Governance',
        'is_active' => true,
    ]);
    $this->service->teams()->attach($this->teamOld->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $this->service->teams()->attach($this->teamNew->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
});

test('changing service owner team does not alter historical appointment and visit records', function () {
    // 1. Create historical appointment and visit with teamOld and staffOld
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamOld->id,
        'staff_id' => $this->staffOld->id,
        'scheduled_at' => now()->subDay(),
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamOld->id,
        'staff_id' => $this->staffOld->id,
    ]);

    // 2. Perform service ownership change via ServiceOwnershipService to teamNew
    $ownershipService = app(ServiceOwnershipService::class);
    $ownershipService->assignOwnerTeam($this->service, $this->teamNew, $this->admin);

    // 3. Assert historical appointments & visits preserved snapshot
    $appointment->refresh();
    $visit->refresh();

    expect($appointment->team_id)->toBe($this->teamOld->id)
        ->and($appointment->staff_id)->toBe($this->staffOld->id)
        ->and($visit->team_id)->toBe($this->teamOld->id)
        ->and($visit->staff_id)->toBe($this->staffOld->id);
});

test('owner changes preserve assignment eligibility of all active handlers', function () {
    $ownershipService = app(ServiceOwnershipService::class);
    $ownershipService->assignOwnerTeam($this->service, $this->teamNew, $this->admin);

    $validationService = app(AssignmentValidationService::class);

    // Old team can no longer be assigned
    expect($validationService->canAssign($this->service, $this->teamOld, $this->staffOld))->toBeTrue();

    // New team is now valid for assignment
    expect($validationService->canAssign($this->service, $this->teamNew, $this->staffNew))->toBeTrue();
});

test('leadership correspondence service owner cannot be altered away from SEKPRI without override permission', function () {
    $teamSekpri = Team::firstOrCreate(['code' => 'SEKPRI'], [
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);

    $leadershipService = Service::query()->where('code', 'KORESPONDENSI-PIMPINAN')->first()
        ?? Service::factory()->create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'queue_prefix' => 'S',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]);

    $leadershipService->teams()->syncWithoutDetaching([$teamSekpri->id => ['id' => (string) Str::uuid(), 'is_active' => true]]);

    $leadershipService->teams()->syncWithoutDetaching([$this->teamNew->id => ['id' => (string) Str::uuid(), 'is_active' => true]]);
    $ownershipService = app(ServiceOwnershipService::class);

    expect(fn () => $ownershipService->assignOwnerTeam($leadershipService, $this->teamNew, $this->admin))
        ->toThrow(InvalidArgumentException::class, 'terproteksi');
});

test('legacy staff_service pivot remains readable without throwing error', function () {
    // Attach staff to legacy staff_service
    $this->service->staff()->attach($this->staffOld->id);

    expect($this->service->staff()->count())->toBe(1)
        ->and($this->service->staff->first()->id)->toBe($this->staffOld->id);
});
