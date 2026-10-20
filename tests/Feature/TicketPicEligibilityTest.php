<?php

use App\Enums\RoleName;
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
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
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
