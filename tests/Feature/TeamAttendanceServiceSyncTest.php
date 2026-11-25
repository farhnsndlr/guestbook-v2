<?php

use App\Enums\RoleName;
use App\Models\LeadershipServiceAvailability;
use App\Models\Service;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\ServiceAvailabilityService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
        RolePermissionSeeder::class,
        LeadershipServiceSeeder::class,
    ]);

    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $this->sekpri = Team::where('code', 'SEKPRI')->sole();
    $this->leadershipService = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $this->today = now('Asia/Jakarta')->toDateString();

    $this->regularTeam = Team::factory()->create(['code' => 'KOMPETENSI', 'name' => 'Tim Kompetensi', 'is_active' => true]);
    $this->regularService = Service::factory()->create(['code' => 'UJI-KOMPETENSI', 'name' => 'Uji Kompetensi', 'is_active' => true]);
    $this->regularService->teams()->attach($this->regularTeam->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);

    $this->unassignedTeam = Team::factory()->create(['code' => 'UMUM', 'name' => 'Tim Tanpa Layanan', 'is_active' => true]);
});

test('sekpri recorded present individually activates leadership correspondence service in database and ui', function () {
    $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);
    $serviceAvailability = app(ServiceAvailabilityService::class);

    expect($leadershipAvailability->isServiceActive($this->today))->toBeFalse();

    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_id' => $this->sekpri->id,
        'attendance_date' => $this->today,
        'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->assertDatabaseHas('team_attendances', [
        'team_id' => $this->sekpri->id,
        'attendance_date' => $this->today,
        'status' => 'present',
    ]);

    $this->assertDatabaseHas('leadership_service_availabilities', [
        'service_date' => $this->today,
        'status' => 'active',
        'opened_by' => $this->admin->id,
    ]);

    expect($leadershipAvailability->isServiceActive($this->today))->toBeTrue()
        ->and($serviceAvailability->isServiceAvailable($this->leadershipService, $this->today))->toBeTrue();

    $this->get(route('team-attendances.index', ['date' => $this->today]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('team-attendances/index')
            ->where('supportsBulk', true)
            ->where('supportsNotes', true)
            ->where('leadershipServiceAvailability.is_active', true)
            ->where('leadershipServiceAvailability.status', 'active')
        );
});

test('bulk attendance selecting all teams including sekpri activates leadership correspondence and linked services', function () {
    $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);
    $serviceAvailability = app(ServiceAvailabilityService::class);

    $unrecordedOtherTeam = Team::factory()->create(['code' => 'SARPRAS', 'is_active' => true]);
    $unrecordedService = Service::factory()->create(['code' => 'SARPRAS-SVC', 'is_active' => true]);
    $unrecordedService->teams()->attach($unrecordedOtherTeam->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);

    $selectedIds = [$this->sekpri->id, $this->regularTeam->id, $this->unassignedTeam->id];

    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_ids' => $selectedIds,
        'attendance_date' => $this->today,
        'status' => 'present',
        'notes' => 'Hadir seluruh tim terpilih',
    ])->assertRedirect()->assertSessionHasNoErrors();

    foreach ($selectedIds as $teamId) {
        $this->assertDatabaseHas('team_attendances', [
            'team_id' => $teamId,
            'attendance_date' => $this->today,
            'status' => 'present',
            'notes' => 'Hadir seluruh tim terpilih',
        ]);
    }

    $this->assertDatabaseHas('leadership_service_availabilities', [
        'service_date' => $this->today,
        'status' => 'active',
        'opened_by' => $this->admin->id,
    ]);

    $availableIds = $serviceAvailability->getAvailableServices($this->today)->pluck('id');

    expect($leadershipAvailability->isServiceActive($this->today))->toBeTrue()
        ->and($availableIds)->toContain($this->leadershipService->id)
        ->and($availableIds)->toContain($this->regularService->id)
        ->and($availableIds)->not->toContain($unrecordedService->id);
});

test('sekpri recorded absent keeps or sets leadership correspondence inactive', function () {
    $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);
    $serviceAvailability = app(ServiceAvailabilityService::class);

    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_ids' => [$this->sekpri->id, $this->regularTeam->id],
        'attendance_date' => $this->today,
        'status' => 'absent',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->assertDatabaseHas('leadership_service_availabilities', [
        'service_date' => $this->today,
        'status' => 'inactive',
        'closed_by' => $this->admin->id,
    ]);

    $availableIds = $serviceAvailability->getAvailableServices($this->today)->pluck('id');

    expect($leadershipAvailability->isServiceActive($this->today))->toBeFalse()
        ->and($availableIds)->not->toContain($this->leadershipService->id)
        ->and($availableIds)->not->toContain($this->regularService->id);
});

test('updating sekpri attendance status re-synchronizes leadership correspondence availability', function () {
    $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);

    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_id' => $this->sekpri->id,
        'attendance_date' => $this->today,
        'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($leadershipAvailability->isServiceActive($this->today))->toBeTrue();

    $attendance = TeamAttendance::where('team_id', $this->sekpri->id)
        ->where('attendance_date', $this->today)
        ->sole();

    $this->patch(route('team-attendances.update', $attendance), [
        'status' => 'absent',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->assertDatabaseHas('leadership_service_availabilities', [
        'service_date' => $this->today,
        'status' => 'inactive',
        'closed_by' => $this->admin->id,
    ]);
    expect($leadershipAvailability->isServiceActive($this->today))->toBeFalse();

    $this->patch(route('team-attendances.update', $attendance), [
        'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->assertDatabaseHas('leadership_service_availabilities', [
        'service_date' => $this->today,
        'status' => 'active',
        'opened_by' => $this->admin->id,
    ]);
    expect($leadershipAvailability->isServiceActive($this->today))->toBeTrue();
});

test('recording teams without leadership correspondence does not activate leadership service or affect other services', function () {
    $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);
    $serviceAvailability = app(ServiceAvailabilityService::class);

    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_ids' => [$this->unassignedTeam->id, $this->regularTeam->id],
        'attendance_date' => $this->today,
        'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(LeadershipServiceAvailability::whereDate('service_date', $this->today)->exists())->toBeFalse()
        ->and($leadershipAvailability->isServiceActive($this->today))->toBeFalse();

    $availableIds = $serviceAvailability->getAvailableServices($this->today)->pluck('id');
    expect($availableIds)->toContain($this->regularService->id)
        ->and($availableIds)->not->toContain($this->leadershipService->id);
});

test('bulk attendance sync rolls back completely if synchronization fails', function () {
    $event = 'eloquent.saving: '.LeadershipServiceAvailability::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Simulated leadership availability failure');
    });

    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->admin)->post(route('team-attendances.store'), [
            'team_ids' => [$this->sekpri->id, $this->regularTeam->id],
            'attendance_date' => $this->today,
            'status' => 'present',
        ]))->toThrow(RuntimeException::class, 'Simulated leadership availability failure');

        expect(TeamAttendance::whereDate('attendance_date', $this->today)->count())->toBe(0)
            ->and(LeadershipServiceAvailability::whereDate('service_date', $this->today)->count())->toBe(0);
    } finally {
        Event::forget($event);
    }
});
