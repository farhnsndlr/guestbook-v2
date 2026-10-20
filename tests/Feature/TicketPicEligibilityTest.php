<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use App\Services\VisitWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->service = Service::factory()->create(['name' => 'Layanan Utama', 'is_active' => true]);

    $this->teamA = Team::factory()->create(['name' => 'Tim Alfa', 'code' => 'ALFA', 'is_active' => true]);
    $this->teamA->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $this->teamB = Team::factory()->create(['name' => 'Tim Beta', 'code' => 'BETA', 'is_active' => true]);

    $this->staffUserA = User::factory()->create(['email' => 'pic.a@example.test']);
    $this->staffUserA->assignRole(RoleName::STAFF->value);

    $this->staffA = Staff::factory()->create([
        'user_id' => $this->staffUserA->id,
        'email' => 'pic.a@example.test',
        'name' => 'PIC Alfa',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $this->staffA);
    app(StaffAssignmentService::class)->assign($this->staffA, $this->service->id);

    $this->staffUserB = User::factory()->create(['email' => 'pic.b@example.test']);
    $this->staffUserB->assignRole(RoleName::STAFF->value);

    $this->staffB = Staff::factory()->create([
        'user_id' => $this->staffUserB->id,
        'email' => 'pic.b@example.test',
        'name' => 'PIC Beta',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamB, $this->staffB);
});

test('assignment succeeds for eligible pic', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasNoErrors();
    $visit->refresh();
    expect($visit->staff_id)->toBe($this->staffA->id)
        ->and($visit->team_id)->toBe($this->teamA->id);
});

test('assignment succeeds for active member of handler team without requiring legacy individual mapping', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $staffTeamMember = Staff::factory()->create([
        'email' => 'teammember@example.test',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $staffTeamMember);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $staffTeamMember->id,
    ]);

    $response->assertSessionHasNoErrors();
    $visit->refresh();
    expect($visit->staff_id)->toBe($staffTeamMember->id)
        ->and($visit->team_id)->toBe($this->teamA->id);
});

test('assignment rejected if pic team does not handle service', function (): void {
    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffB->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
    $visit->refresh();
    expect($visit->staff_id)->toBeNull();
});

test('assignment rejected if pic has ambiguous active team memberships', function (): void {
    TeamMembership::create([
        'team_id' => $this->teamB->id,
        'staff_id' => $this->staffA->id,
        'is_active' => true,
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
});

test('assignment rejected if pic effective email is invalid', function (): void {
    $this->staffUserA->update(['email' => 'invalid-email']);
    $this->staffA->update(['email' => 'invalid-email']);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
});

test('team_id is derived from pic active team regardless of client input', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    // Client maliciously passes spoofed teamB id
    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'team_id' => $this->teamB->id,
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasNoErrors();
    $visit->refresh();
    expect($visit->team_id)->toBe($this->teamA->id)
        ->and($visit->team_id)->not->toBe($this->teamB->id)
        ->and($visit->staff_id)->toBe($this->staffA->id);
});

test('reassignment records audit trail with reason and actor', function (): void {
    $staffUserA2 = User::factory()->create(['email' => 'pic.a2@example.test']);
    $staffUserA2->assignRole(RoleName::STAFF->value);

    $staffA2 = Staff::factory()->create([
        'user_id' => $staffUserA2->id,
        'email' => 'pic.a2@example.test',
        'name' => 'PIC Alfa Pengganti',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $staffA2);
    app(StaffAssignmentService::class)->assign($staffA2, $this->service->id);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('appointments.assignment.update', $appointment), [
        'staff_id' => $staffA2->id,
        'reason' => 'Pergantian jadwal dinas luar',
    ]);

    $response->assertSessionHasNoErrors();
    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staffA2->id);

    $history = $appointment->assignmentHistories()->latest('id')->first();
    expect($history->previous_staff_id)->toBe($this->staffA->id)
        ->and($history->new_staff_id)->toBe($staffA2->id)
        ->and($history->action)->toBe('reassigned')
        ->and($history->reason)->toBe('Pergantian jadwal dinas luar')
        ->and($history->assigned_by)->toBe($this->frontOffice->id);
});

test('reassignment to ineligible pic is rejected and preserves previous assignment and history', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'status' => 'Pending',
    ]);

    $appointment->assignmentHistories()->create([
        'previous_team_id' => null,
        'new_team_id' => $this->teamA->id,
        'previous_staff_id' => null,
        'new_staff_id' => $this->staffA->id,
        'action' => 'assigned',
        'reason' => 'Penugasan awal',
        'assigned_by' => $this->admin->id,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('appointments.assignment.update', $appointment), [
        'staff_id' => $this->staffB->id, // staffB is ineligible because teamB does not handle service
        'reason' => 'Coba alihkan ke tim yang salah',
    ]);

    $response->assertSessionHasErrors('staff_id');
    $appointment->refresh();
    expect($appointment->staff_id)->toBe($this->staffA->id)
        ->and($appointment->team_id)->toBe($this->teamA->id)
        ->and($appointment->assignmentHistories()->count())->toBe(1);
});

test('appointment assignment does not require individual pic presence', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
        'status' => 'Pending',
    ]);

    // Notice: TeamAttendance is NOT created for teamA on appointment assignment
    $response = $this->actingAs($this->frontOffice)->put(route('appointments.assignment.update', $appointment), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasNoErrors();
    $appointment->refresh();
    expect($appointment->staff_id)->toBe($this->staffA->id);
});

test('reassigning approved appointment enqueues calendar outbox update without duplicates', function (): void {
    config(['google-calendar.enabled' => true]);

    $staffUserA2 = User::factory()->create(['email' => 'pic.a2@example.test']);
    $staffUserA2->assignRole(RoleName::STAFF->value);

    $staffA2 = Staff::factory()->create([
        'user_id' => $staffUserA2->id,
        'email' => 'pic.a2@example.test',
        'name' => 'PIC Alfa Dua',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $staffA2);
    app(StaffAssignmentService::class)->assign($staffA2, $this->service->id);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'status' => 'Approved',
        'calendar_snapshotted_at' => now(),
        'calendar_duration_minutes' => 60,
        'calendar_ends_at' => now()->addMinutes(60),
        'calendar_location' => 'Ruang Rapat Utama',
        'calendar_attendee_email' => 'visitor@example.test',
        'scheduled_at' => now()->addDay(),
    ]);

    $initialOutboxCount = GoogleCalendarOutboxItem::count();

    app(MeetingAssignmentService::class)->assign(
        $appointment,
        $this->teamA,
        $staffA2,
        $this->admin,
        'Rotasi piket layanan',
    );

    expect(GoogleCalendarOutboxItem::count())->toBeGreaterThan($initialOutboxCount);

    $latestItem = GoogleCalendarOutboxItem::latest('id')->first();
    expect($latestItem->appointment_id)->toBe($appointment->id)
        ->and($latestItem->operation->value)->toBe('upsert');

    $builder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $builder->build($appointment->fresh());

    $attendeeEmails = collect($payload['attendees'])->pluck('email')->all();
    expect($attendeeEmails)->toContain($staffUserA2->email)
        ->and($attendeeEmails)->not->toContain('visitor@example.test');
});

test('unmapping staff from master service does not block existing active ticket transition', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'visit_status' => 'Verified',
        'started_at' => null,
    ]);

    // Unmap staffA from service in staff_service
    app(StaffAssignmentService::class)->remove($this->staffA, $this->service->id);

    // Starting service on existing active ticket must NOT be blocked just because master mapping changed
    $workflow = app(VisitWorkflowService::class);
    $workflow->startService($visit, 'Memulai layanan', $this->frontOffice);

    $visit->refresh();
    expect($visit->visit_status)->toBe('In Service');
});

test('assignment succeeds when owner or leader is unavailable but active handler team member exists', function (): void {
    $this->service->forceFill(['owner_team_id' => $this->teamB->id])->save();

    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
        'ticket_number' => 'UTAMA-01',
    ]);

    $optionsResponse = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));
    $optionsResponse->assertOk();
    $data = $optionsResponse->json();

    expect($data['default_staff_id'])->toBeNull()
        ->and(collect($data['candidates'])->pluck('id')->all())->toContain($this->staffA->id);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasNoErrors();
    $visit->refresh();
    expect($visit->staff_id)->toBe($this->staffA->id)
        ->and($visit->team_id)->toBe($this->teamA->id)
        ->and($visit->ticket_number)->toBe('UTAMA-01');
});

test('inactive or soft deleted staff are not offered as candidates', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $inactiveStaff = Staff::factory()->create([
        'email' => 'inactive@example.test',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $inactiveStaff);
    $inactiveStaff->update(['is_active' => false]);

    $deletedStaff = Staff::factory()->create([
        'email' => 'deleted@example.test',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $deletedStaff);
    $deletedStaff->delete();

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));
    $response->assertOk();
    $data = $response->json();

    $candidateIds = collect($data['candidates'])->pluck('id')->all();
    expect($candidateIds)->not->toContain($inactiveStaff->id)
        ->and($candidateIds)->not->toContain($deletedStaff->id)
        ->and($candidateIds)->toContain($this->staffA->id);
});

test('unauthorized roles are strictly forbidden from assigning pic', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $staffUser = $this->staffUserA;

    $this->actingAs($visitorUser)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ])->assertForbidden();

    $this->actingAs($staffUser)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ])->assertForbidden();

    $this->actingAs($this->admin)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ])->assertSessionHasNoErrors();

    expect($visit->fresh()->staff_id)->toBe($this->staffA->id);
});

test('leadership correspondence strictly enforces sekpri team and role', function (): void {
    $sekpri = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        ['name' => 'Sekretariat Pimpinan', 'is_active' => true]
    );

    $leadershipService = Service::updateOrCreate(
        ['code' => 'KORESPONDENSI-PIMPINAN'],
        [
            'name' => 'Korespondensi Pimpinan',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]
    );
    $leadershipService->teams()->syncWithoutDetaching([
        $sekpri->id => ['id' => (string) Str::uuid(), 'is_active' => true],
    ]);

    TeamAttendance::factory()->create([
        'team_id' => $sekpri->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    app(LeadershipServiceAvailabilityService::class)->open($this->admin, now('Asia/Jakarta')->toDateString());

    $visit = Visit::factory()->create([
        'service_id' => $leadershipService->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ])->assertSessionHasErrors('staff_id');

    $secUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $secStaff = Staff::factory()->create([
        'user_id' => $secUser->id,
        'email' => $secUser->email,
        'name' => 'Sekretaris Valid',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($sekpri, $secStaff);

    $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $secStaff->id,
    ])->assertSessionHasNoErrors();

    $visit->refresh();
    expect($visit->staff_id)->toBe($secStaff->id)
        ->and($visit->team_id)->toBe($sekpri->id);
});

test('assignment preserves ticket number and appends history without altering previous logs', function (): void {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
        'ticket_number' => 'UTAMA-42',
    ]);

    $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ])->assertSessionHasNoErrors();

    $visit->refresh();
    expect($visit->ticket_number)->toBe('UTAMA-42')
        ->and($visit->assignmentHistories()->count())->toBe(1);

    $firstHistory = $visit->assignmentHistories()->first();
    expect($firstHistory->action)->toBe('assigned')
        ->and($firstHistory->new_staff_id)->toBe($this->staffA->id)
        ->and($firstHistory->assigned_by)->toBe($this->frontOffice->id);
});

test('walk in created previous day without queue date offers candidates and succeeds assignment when team is present today', function (): void {
    $yesterday = now('Asia/Jakarta')->subDay();
    $today = now('Asia/Jakarta')->toDateString();

    // Visit created yesterday without queue_date or ticket_number
    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
        'queue_date' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'arrived_at' => $yesterday->setTime(20, 57, 10)->utc(),
        'created_at' => $yesterday->setTime(20, 57, 10)->utc(),
    ]);

    $originalArrivedAt = $visit->arrived_at->toIso8601String();
    $originalCreatedAt = $visit->created_at->toIso8601String();

    // SARPRAS/teamA is recorded present TODAY, but unrecorded yesterday
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => $today,
        'status' => 'present',
    ]);

    DB::table('service_queue_counters')->insert([
        'queue_date' => $today,
        'queue_type' => 'walk_in',
        'service_id' => $this->service->id,
        'last_number' => 0,
    ]);

    // 1. Visit options returns candidates based on today operational date
    $optionsResponse = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));
    $optionsResponse->assertOk();
    $data = $optionsResponse->json();

    expect($data['operational_date'])->toBe($today)
        ->and($data['team_status'])->toBe('present')
        ->and(collect($data['candidates'])->pluck('id')->all())->toContain($this->staffA->id);

    // 2. Assignment succeeds without altering historical arrived_at
    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasNoErrors();
    $visit->refresh();

    expect($visit->staff_id)->toBe($this->staffA->id)
        ->and($visit->team_id)->toBe($this->teamA->id)
        ->and($visit->arrived_at->toIso8601String())->toBe($originalArrivedAt)
        ->and($visit->created_at->toIso8601String())->toBe($originalCreatedAt)
        ->and($visit->queue_date?->toDateString())->toBe($today)
        ->and($visit->assignmentHistories()->count())->toBe(1);
});

test('walk in without queue date is rejected with proper reason when team is absent today', function (): void {
    $today = now('Asia/Jakarta')->toDateString();

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
        'queue_date' => null,
        'ticket_number' => null,
        'arrived_at' => now('Asia/Jakarta')->subDay()->setTime(20, 0)->utc(),
    ]);

    // Team marked absent today
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => $today,
        'status' => 'absent',
    ]);

    // 1. Visit options returns absent status and specific empty reason
    $optionsResponse = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));
    $optionsResponse->assertOk();
    $data = $optionsResponse->json();

    expect($data['team_status'])->toBe('absent')
        ->and($data['empty_reason'])->toContain('tidak hadir')
        ->and($data['candidates'])->toBeEmpty();

    // 2. Assignment attempt is rejected by backend
    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
    expect($visit->fresh()->staff_id)->toBeNull();
});

test('visit with existing queue date preserves its original ticket date and is not altered by today presence', function (): void {
    $pastDate = '2026-10-01';
    $today = now('Asia/Jakarta')->toDateString();

    // Numbered visit with established queue_date
    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'queue_date' => $pastDate,
        'ticket_number' => 'UTAMA-01',
    ]);

    // Team present on ticket date
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => $pastDate,
        'status' => 'present',
    ]);

    $availability = app(ServiceAvailabilityService::class);
    expect($availability->visitOperationalDate($visit))->toBe($pastDate)
        ->and($availability->hasIssuedTicket($visit))->toBeTrue();

    // Options query uses past ticket date
    $response = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));
    $response->assertOk();
    expect($response->json('operational_date'))->toBe($pastDate);
});
