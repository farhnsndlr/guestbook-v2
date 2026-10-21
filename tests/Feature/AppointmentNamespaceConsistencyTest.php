<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Services\MeetingAssignmentService;
use App\Services\QueueNamespaceApprovalService;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    app(RbacService::class)->syncRolesAndPermissions();

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->service = Service::factory()->create(['queue_prefix' => 'T', 'is_active' => true]);
    $this->team = Team::factory()->create(['is_active' => true]);
    app(TeamManagementService::class)->mapService($this->team, $this->service);
    $this->service->owner_team_id = $this->team->id;
    $this->service->save();

    $this->staff = Staff::factory()->create(['user_id' => null, 'is_active' => true]);
    app(TeamManagementService::class)->addMember($this->team, $this->staff);
    app(StaffAssignmentService::class)->assign($this->staff, $this->service->id);
});

test('appointment operational date follows the scheduled date and an issued queue date', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'scheduled_at' => CarbonImmutable::parse('2026-11-03 09:00:00', 'Asia/Jakarta'),
    ]);

    $availability = app(ServiceAvailabilityService::class);
    expect($availability->appointmentOperationalDate($appointment))->toBe('2026-11-03');

    $appointment->forceFill(['queue_date' => '2026-11-05'])->save();

    expect($availability->appointmentOperationalDate($appointment->fresh()))->toBe('2026-11-05');
});

test('appointment assignment options use the scheduled date, not today', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-21 07:00:00', 'Asia/Jakarta'));
    TeamAttendance::factory()->create([
        'team_id' => $this->team->id,
        'attendance_date' => '2026-11-03',
        'status' => 'present',
    ]);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-11-03 09:00:00', 'Asia/Jakarta'),
    ]);

    $response = $this->actingAs($this->frontOffice)->getJson(route('appointments.assignment-options', $appointment));
    $response->assertOk();

    expect($response->json('operational_date'))->toBe('2026-11-03')
        ->and($response->json('owner_team.status'))->toBe('present');
});

test('approved appointment namespace lets assignment issue exactly one number', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'assigned_by' => null,
        'assigned_at' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-11-03 09:00:00', 'Asia/Jakarta'),
    ]);

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    app(QueueNamespaceApprovalService::class)->approve($this->service, '2026-11-03', 'appointment', 0, $admin);

    $assignment = app(MeetingAssignmentService::class);
    $assignment->assign($appointment, $this->team, $this->staff, $this->frontOffice);

    $appointment->refresh();
    expect($appointment->ticket_number)->toBe('AT-01')
        ->and($appointment->queue_date?->toDateString())->toBe('2026-11-03')
        ->and($appointment->queue_number)->toBe(1)
        ->and(DB::table('service_ticket_issuances')->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);

    $assignment->assign($appointment->fresh(), $this->team, $this->staff, $this->frontOffice);

    expect($appointment->fresh()->ticket_number)->toBe('AT-01')
        ->and(DB::table('service_ticket_issuances')->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);

    expect(Str::isUuid($appointment->ticket_issuance_id))->toBeTrue();
});

test('appointment ticket numbers are scoped to their queue date', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $approval = app(QueueNamespaceApprovalService::class);
    $approval->approve($this->service, '2026-11-03', 'appointment', 0, $admin);
    $approval->approve($this->service, '2026-11-04', 'appointment', 0, $admin);

    $assignment = app(MeetingAssignmentService::class);
    $first = Appointment::factory()->create([
        'service_id' => $this->service->id, 'staff_id' => null, 'team_id' => null,
        'ticket_number' => null, 'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-11-03 09:00:00', 'Asia/Jakarta'),
    ]);
    $second = Appointment::factory()->create([
        'service_id' => $this->service->id, 'staff_id' => null, 'team_id' => null,
        'ticket_number' => null, 'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-11-04 09:00:00', 'Asia/Jakarta'),
    ]);

    $assignment->assign($first, $this->team, $this->staff, $this->frontOffice);
    $assignment->assign($second, $this->team, $this->staff, $this->frontOffice);

    expect($first->fresh()->ticket_number)->toBe('AT-01')
        ->and($second->fresh()->ticket_number)->toBe('AT-01')
        ->and(DB::table('service_ticket_issuances')->count())->toBe(2);
});

test('a legacy appointment on the same date still blocks a colliding number', function (): void {
    Appointment::factory()->create([
        'service_id' => $this->service->id,
        'ticket_number' => 'AT-01',
        'queue_date' => null,
        'ticket_lifecycle_version' => null,
        'scheduled_at' => CarbonImmutable::parse('2026-11-03 08:00:00', 'Asia/Jakarta'),
    ]);

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    app(QueueNamespaceApprovalService::class)->approve($this->service, '2026-11-03', 'appointment', 0, $admin);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id, 'staff_id' => null, 'team_id' => null,
        'ticket_number' => null, 'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-11-03 09:00:00', 'Asia/Jakarta'),
    ]);

    expect(fn () => app(MeetingAssignmentService::class)->assign($appointment, $this->team, $this->staff, $this->frontOffice))
        ->toThrow(ValidationException::class);
    expect($appointment->fresh()->ticket_number)->toBeNull()
        ->and(DB::table('service_ticket_issuances')->count())->toBe(0);
});
