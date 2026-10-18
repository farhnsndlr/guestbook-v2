<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarGatewayResult;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use App\Services\GoogleCalendar\GoogleCalendarReconciliationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('assignment-letters');
    Appointment::created(function (Appointment $appointment): void {
        $file = UploadedFile::fake()->create('surat-tugas.pdf', 1, 'application/pdf');
        $path = $file->store('letters', 'assignment-letters');
        $appointment->assignmentLetter()->create(['file_path' => $path, 'file_name' => 'surat-tugas.pdf', 'file_size' => $file->getSize()]);
    });
    Config::set('google-calendar.enabled', true);
    Config::set('google-calendar.calendar_id', 'primary');
    Config::set('google-calendar.location', 'Ruang Tamu Konsultasi');

    $this->visitorUser = User::factory()->create(['email' => 'visitor.reconcile@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'visitor.reconcile@example.com',
    ]);
    $this->service = Service::factory()->create([
        'name' => 'Layanan Konsultasi Teknis',
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 60,
    ]);
    $this->team = presentServiceTeam($this->service);
    $this->staff = Staff::factory()->create();
    $this->team->memberships()->create(['staff_id' => $this->staff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $this->service->staff()->attach($this->staff->id);

    $this->workflow = app(AppointmentWorkflowService::class);
    $this->outboxService = app(GoogleCalendarOutboxService::class);
    $this->mockGateway = Mockery::mock(GoogleCalendarGateway::class);
    $this->reconciliationService = new GoogleCalendarReconciliationService($this->mockGateway, $this->outboxService);
});

test('1. consistent mapping produces no new outbox operations', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    $mapping->update(['sync_status' => GoogleCalendarSyncStatus::Synced]);

    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $mapping->google_event_id, 'status' => 'confirmed']));

    $initialOutboxCount = GoogleCalendarOutboxItem::count();

    $report = $this->reconciliationService->reconcile();

    expect($report->checkedCount)->toBe(1)
        ->and($report->consistentCount)->toBe(1)
        ->and($report->driftCount)->toBe(0)
        ->and($report->outboxScheduledCount)->toBe(0)
        ->and(GoogleCalendarOutboxItem::count())->toBe($initialOutboxCount);
});

test('2. missing event for active approved appointment schedules upsert idempotently', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    $mapping->update(['sync_status' => GoogleCalendarSyncStatus::Failed]);

    // Provider returns 404 not found
    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound());

    $report = $this->reconciliationService->reconcile();

    expect($report->driftCount)->toBe(1)
        ->and($report->outboxScheduledCount)->toBe(1);

    $latestOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('status', GoogleCalendarOutboxStatus::Pending)
        ->latest('created_at')
        ->first();

    expect($latestOutbox)->not->toBeNull()
        ->and($latestOutbox->operation)->toBe(GoogleCalendarOutboxOperation::Upsert);
});

test('3. cancelled appointment with lingering active event on provider schedules cancel', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);
    $this->workflow->cancel($appointment->fresh());

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();

    // Provider still returns confirmed active event
    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $mapping->google_event_id, 'status' => 'confirmed']));

    $report = $this->reconciliationService->reconcile();

    expect($report->driftCount)->toBe(1)
        ->and($report->outboxScheduledCount)->toBe(1);

    $cancelOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Cancel)
        ->where('status', GoogleCalendarOutboxStatus::Pending)
        ->first();

    expect($cancelOutbox)->not->toBeNull();
});

test('4. already cancelled event on provider is handled consistently without new outbox items', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);
    $this->workflow->cancel($appointment->fresh());

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();

    // Provider confirms status is cancelled
    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $mapping->google_event_id, 'status' => 'cancelled']));

    $outboxCountBefore = GoogleCalendarOutboxItem::count();
    $report = $this->reconciliationService->reconcile();

    expect($report->consistentCount)->toBe(1)
        ->and($report->driftCount)->toBe(0)
        ->and($report->outboxScheduledCount)->toBe(0)
        ->and(GoogleCalendarOutboxItem::count())->toBe($outboxCountBefore);
});

test('6. repeated reconciliation run does not duplicate outbox operations', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();

    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->twice()
        ->andReturn(GoogleCalendarGatewayResult::notFound());

    $this->reconciliationService->reconcile();
    $countAfterFirst = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count();

    $this->reconciliationService->reconcile();
    $countAfterSecond = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count();

    expect($countAfterSecond)->toBe($countAfterFirst);
});

test('8. item with active worker lease is skipped and not re-scheduled concurrently', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $outboxItem = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    $outboxItem->update([
        'status' => GoogleCalendarOutboxStatus::Processing,
        'claim_token' => 'active-claim-token',
        'lease_expires_at' => Carbon::now()->addMinutes(5),
    ]);

    // Gateway should NOT be called because active lease exists
    $this->mockGateway->shouldNotReceive('getEvent');

    $report = $this->reconciliationService->reconcile();
    expect($report->consistentCount)->toBe(1)
        ->and($report->driftCount)->toBe(0);
});

test('9. reconnect required halts further provider queries and reports status', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();

    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::reconnectRequired('token_invalid', 'Refresh token expired'));

    $report = $this->reconciliationService->reconcile();

    expect($report->reconnectRequiredCount)->toBe(1)
        ->and($report->driftCount)->toBe(1)
        ->and($report->outboxScheduledCount)->toBe(0)
        ->and($report->errors)->toContain("Mapping {$mapping->id}: token_invalid");
});

test('11. reconciliation report and logs do not leak credentials or sensitive tokens', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();

    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::transientFailure('network_timeout', 'Connection timed out'));

    $report = $this->reconciliationService->reconcile();
    $reportArray = $report->toArray();
    $json = json_encode($reportArray);

    expect($json)->not->toContain('access_token')
        ->not->toContain('refresh_token')
        ->not->toContain('Authorization')
        ->not->toContain('secret')
        ->not->toContain('password');
});
