<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\ServiceWorkflowType;
use App\Jobs\ProcessGoogleCalendarOutboxJob;
use App\Jobs\ReconcileGoogleCalendarJob;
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
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use App\Services\GoogleCalendar\GoogleCalendarReconciliationService;
use Illuminate\Console\Scheduling\Schedule;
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

    $this->visitorUser = User::factory()->create(['email' => 'visitor.audit@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'visitor.audit@example.com',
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
    $this->worker = new GoogleCalendarOutboxWorker($this->mockGateway);
    $this->reconciliationService = new GoogleCalendarReconciliationService($this->mockGateway, $this->outboxService);
});

test('scheduler registers outbox worker and reconciliation jobs with withoutOverlapping', function () {
    $schedule = app(Schedule::class);
    $events = collect($schedule->events());

    $workerEvent = $events->first(function ($event) {
        return str_contains($event->description ?? '', ProcessGoogleCalendarOutboxJob::class)
            || str_contains((string) $event->command, 'ProcessGoogleCalendarOutboxJob');
    });

    $reconcileEvent = $events->first(function ($event) {
        return str_contains($event->description ?? '', ReconcileGoogleCalendarJob::class)
            || str_contains((string) $event->command, 'ReconcileGoogleCalendarJob');
    });

    expect($workerEvent)->not->toBeNull()
        ->and($workerEvent->withoutOverlapping)->toBeTrue()
        ->and($reconcileEvent)->not->toBeNull()
        ->and($reconcileEvent->withoutOverlapping)->toBeTrue();
});

test('reconciliation during cancellation does not revive cancelled event', function () {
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

    // Provider reports event is missing (404)
    $this->mockGateway->shouldReceive('getEvent')
        ->with($mapping->google_event_id)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound());

    $report = $this->reconciliationService->reconcile();

    // Mapping should stay cancelled and no upsert should be created
    expect($report->consistentCount)->toBe(1)
        ->and($report->driftCount)->toBe(0)
        ->and(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->where('operation', GoogleCalendarOutboxOperation::Upsert)->where('status', GoogleCalendarOutboxStatus::Pending)->count())->toBe(0);
});

test('outbox worker max attempts transition item to dead status without indefinite loop', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    // Set to 4 previous attempts
    $item->update(['attempts' => 4]);

    $claimed = $this->worker->claimNextEligible();
    expect($claimed->attempts)->toBe(5);

    $this->mockGateway->shouldReceive('getEvent')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::transientFailure('gateway_timeout', 'Gateway timeout 504'));

    $processed = $this->worker->process($claimed);
    expect($processed)->toBeFalse();

    $fresh = $item->fresh();
    expect($fresh->status)->toBe(GoogleCalendarOutboxStatus::Dead)
        ->and($fresh->last_error_code)->toBe('max_attempts_exceeded');

    // Dead items are not claimed on subsequent runs
    $nextClaim = $this->worker->claimNextEligible();
    expect($nextClaim)->toBeNull();
});

test('unknown mutation result is treated as transient failure with retry', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $claimed = $this->worker->claimNextEligible();

    $this->mockGateway->shouldReceive('getEvent')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound());

    $this->mockGateway->shouldReceive('createEvent')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::unknownMutation('mutation_timeout_unknown'));

    $processed = $this->worker->process($claimed);
    expect($processed)->toBeFalse();

    $fresh = $claimed->fresh();
    expect($fresh->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($fresh->last_error_code)->toBe('mutation_timeout_unknown')
        ->and($fresh->available_at)->toBeGreaterThan(now());
});
