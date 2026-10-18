<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    Storage::fake('assignment-letters');
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->service = Service::factory()->create(['name' => 'Layanan Isolasi Historis', 'is_active' => true, 'default_duration_minutes' => 60]);

    $this->teamA = Team::factory()->create(['name' => 'Tim Alfa', 'code' => 'ALFA', 'is_active' => true]);
    $this->teamA->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);

    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $this->staffUserA = User::factory()->create(['email' => 'pic.alfa@example.test']);
    $this->staffUserA->assignRole(RoleName::STAFF->value);

    $this->staffA = Staff::factory()->create([
        'user_id' => $this->staffUserA->id,
        'email' => 'pic.alfa@example.test',
        'name' => 'PIC Alfa',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->teamA, $this->staffA);
    app(StaffAssignmentService::class)->assign($this->staffA, $this->service->id);

    $this->visitor = Visitor::factory()->create(['email' => 'pengunjung@example.test']);
});

test('unmapping staff from service does not rewrite historical ticket assignments, ticket numbers, or outbox', function (): void {
    config(['google-calendar.enabled' => true]);

    // 1. Create and assign visit
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
    ]);
    app(MeetingAssignmentService::class)->assign($visit, $this->teamA, $this->staffA, $this->frontOffice, 'Penugasan awal visit');
    $visitTicketNumber = $visit->fresh()->ticket_number;

    // 2. Create and approve appointment (creates calendar mapping and outbox)
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'scheduled_at' => now()->addDay(),
        'status' => 'Pending',
    ]);
    app(MeetingAssignmentService::class)->assign($appointment, $this->teamA, $this->staffA, $this->frontOffice, 'Penugasan awal appointment');
    $apptTicketNumber = $appointment->fresh()->ticket_number;

    Storage::disk('assignment-letters')->put("appointment-letters/{$appointment->id}.pdf", 'surat-tugas');
    $appointment->assignmentLetter()->create([
        'file_path' => "appointment-letters/{$appointment->id}.pdf",
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 1024,
    ]);
    app(AppointmentWorkflowService::class)->approve($appointment, 'Disetujui', $this->admin);

    $appointment->refresh();
    $initialOutboxCount = GoogleCalendarOutboxItem::count();
    expect($initialOutboxCount)->toBeGreaterThan(0);

    // Snapshot state before unmapping
    $visitStateBefore = $visit->fresh()->only(['id', 'service_id', 'team_id', 'staff_id', 'ticket_number', 'visit_status']);
    $visitHistoryBefore = $visit->assignmentHistories()->get()->toArray();
    $apptStateBefore = $appointment->fresh()->only(['id', 'service_id', 'team_id', 'staff_id', 'ticket_number', 'status']);
    $apptHistoryBefore = $appointment->assignmentHistories()->get()->toArray();

    Mail::fake(); // Clear sent emails counter

    // 3. Official unmap of staffA from service
    app(StaffAssignmentService::class)->remove($this->staffA, $this->service->id);
    expect($this->staffA->services()->whereKey($this->service->id)->exists())->toBeFalse();

    // 4. Assert historical tickets and assignment histories are completely unchanged
    expect($visit->fresh()->only(array_keys($visitStateBefore)))->toBe($visitStateBefore)
        ->and($visit->assignmentHistories()->get()->toArray())->toBe($visitHistoryBefore)
        ->and($appointment->fresh()->only(array_keys($apptStateBefore)))->toBe($apptStateBefore)
        ->and($appointment->assignmentHistories()->get()->toArray())->toBe($apptHistoryBefore);

    // 5. Assert no rogue reassignment emails or outbox items were generated
    Mail::assertNothingSent();
    expect(GoogleCalendarOutboxItem::count())->toBe($initialOutboxCount);

    // 6. Assert new assignments to staffA are now strictly rejected
    $newVisit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
    ]);
    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $newVisit), [
        'staff_id' => $this->staffA->id,
    ]);
    $response->assertSessionHasErrors('staff_id');
});

test('moving staff to another team preserves historical team_id on past tickets', function (): void {
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
    ]);
    app(MeetingAssignmentService::class)->assign($visit, $this->teamA, $this->staffA, $this->frontOffice, 'Penugasan Alfa');

    $teamB = Team::factory()->create(['name' => 'Tim Beta', 'code' => 'BETA', 'is_active' => true]);

    // Move staff from Team Alfa to Team Beta
    app(TeamManagementService::class)->addMember($teamB, $this->staffA);
    expect($this->staffA->activeTeams()->sole()->id)->toBe($teamB->id);

    // Historical ticket still has teamA id
    $visit->refresh();
    expect($visit->team_id)->toBe($this->teamA->id)
        ->and($visit->staff_id)->toBe($this->staffA->id);

    $history = $visit->assignmentHistories()->latest('id')->first();
    expect($history->new_team_id)->toBe($this->teamA->id);
});
