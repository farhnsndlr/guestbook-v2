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
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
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
    Config::set('google-calendar.location', 'Ruang Rapat Utama');

    $this->visitorUser = User::factory()->create(['email' => 'visitor.worker@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'visitor.worker@example.com',
    ]);
    $this->service = Service::factory()->create([
        'name' => 'Layanan Konsultasi Pimpinan',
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
});

test('1. pending item that is eligible is successfully claimed by worker', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = $this->worker->claimNextEligible();

    expect($item)->not->toBeNull()
        ->and($item->status)->toBe(GoogleCalendarOutboxStatus::Processing)
        ->and($item->claim_token)->not->toBeNull()
        ->and($item->claim_generation)->toBe(1)
        ->and($item->attempts)->toBe(1)
        ->and($item->lease_expires_at)->toBeGreaterThan(now());
});

test('2. claimed item cannot be re-claimed while lease is still active', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $firstClaim = $this->worker->claimNextEligible(leaseSeconds: 60);
    expect($firstClaim)->not->toBeNull();

    // Second claim immediately finds nothing
    $secondClaim = $this->worker->claimNextEligible(leaseSeconds: 60);
    expect($secondClaim)->toBeNull();
});

test('3. successful upsert updates mapping and completes outbox item', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = $this->worker->claimNextEligible();
    $eventId = $item->payload['event_id'];

    $this->mockGateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound());

    $this->mockGateway->shouldReceive('createEvent')
        ->with($eventId, Mockery::type('array'))
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $processed = $this->worker->process($item);
    expect($processed)->toBeTrue();

    $freshItem = $item->fresh();
    expect($freshItem->status)->toBe(GoogleCalendarOutboxStatus::Completed)
        ->and($freshItem->processed_at)->not->toBeNull()
        ->and($freshItem->claim_token)->toBeNull();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Synced)
        ->and($mapping->last_synced_at)->not->toBeNull();
});

test('4. successful cancel is processed idempotently', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);
    $this->workflow->cancel($appointment->fresh());

    $cancelItem = $this->worker->claimNextEligible();
    expect($cancelItem->operation)->toBe(GoogleCalendarOutboxOperation::Cancel);

    $eventId = $cancelItem->payload['event_id'];
    $this->mockGateway->shouldReceive('deleteEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'cancelled']));

    $processed = $this->worker->process($cancelItem);
    expect($processed)->toBeTrue();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Cancelled);
});

test('5. newer cancel prevents stale upsert worker from committing local state', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    // Worker 1 claims upsert
    $upsertItem = $this->worker->claimNextEligible();
    expect($upsertItem)->not->toBeNull();

    // In the meantime, user cancels appointment
    $this->workflow->cancel($appointment->fresh());

    // Fencing check: upsertItem is now marked superseded in DB
    $this->mockGateway->shouldReceive('getEvent')->andReturn(GoogleCalendarGatewayResult::notFound());
    $this->mockGateway->shouldReceive('createEvent')->andReturn(GoogleCalendarGatewayResult::success());

    $processed = $this->worker->process($upsertItem);
    expect($processed)->toBeFalse();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    expect($mapping->sync_status)->not->toBe(GoogleCalendarSyncStatus::Synced);
});

test('6. worker with expired lease cannot commit results using stale token', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = $this->worker->claimNextEligible(leaseSeconds: 1);
    expect($item)->not->toBeNull();

    // Simulate time passing beyond lease
    Carbon::setTestNow(Carbon::now()->addSeconds(5));

    $this->mockGateway->shouldReceive('getEvent')->andReturn(GoogleCalendarGatewayResult::notFound());
    $this->mockGateway->shouldReceive('createEvent')->andReturn(GoogleCalendarGatewayResult::success());

    $processed = $this->worker->process($item);
    expect($processed)->toBeFalse();

    Carbon::setTestNow();
});

test('7. dead worker item can be recovered after lease expiration', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    // Worker 1 claims with 5 second lease
    $firstClaim = $this->worker->claimNextEligible(leaseSeconds: 5);
    expect($firstClaim->claim_generation)->toBe(1);

    // Advance time past lease
    Carbon::setTestNow(Carbon::now()->addSeconds(10));

    // Worker 2 recovers the dead item
    $recoveredClaim = $this->worker->claimNextEligible();
    expect($recoveredClaim)->not->toBeNull()
        ->and($recoveredClaim->id)->toBe($firstClaim->id)
        ->and($recoveredClaim->claim_generation)->toBe(2)
        ->and($recoveredClaim->attempts)->toBe(2)
        ->and($recoveredClaim->claim_token)->not->toBe($firstClaim->claim_token);

    Carbon::setTestNow();
});

test('8. transient error schedules exponential retry with backoff', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = $this->worker->claimNextEligible();

    $this->mockGateway->shouldReceive('getEvent')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::transientFailure('network_timeout', 'Waktu habis'));

    $processed = $this->worker->process($item);
    expect($processed)->toBeFalse();

    $fresh = $item->fresh();
    expect($fresh->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($fresh->available_at)->toBeGreaterThan(now())
        ->and($fresh->last_error_code)->toBe('network_timeout');
});

test('10. reconnect required marks outbox failed immediately without infinite retry', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = $this->worker->claimNextEligible();

    $this->mockGateway->shouldReceive('getEvent')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::reconnectRequired('token_expired', 'Token kadaluarsa'));

    $processed = $this->worker->process($item);
    expect($processed)->toBeFalse();

    $fresh = $item->fresh();
    expect($fresh->status)->toBe(GoogleCalendarOutboxStatus::Failed)
        ->and($fresh->last_error_code)->toBe('token_expired')
        ->and($fresh->claim_token)->toBeNull();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Failed);
});

test('11. permanent error marks item failed immediately without retry', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = $this->worker->claimNextEligible();

    $this->mockGateway->shouldReceive('getEvent')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::permanentFailure('bad_request', 'Data tidak valid'));

    $processed = $this->worker->process($item);
    expect($processed)->toBeFalse();

    $fresh = $item->fresh();
    expect($fresh->status)->toBe(GoogleCalendarOutboxStatus::Failed)
        ->and($fresh->last_error_code)->toBe('bad_request');
});

test('12. superseded item is not claimed by worker', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);
    $this->workflow->approve($appointment);

    $item = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    $item->update(['status' => GoogleCalendarOutboxStatus::Superseded]);

    $claim = $this->worker->claimNextEligible();
    expect($claim)->toBeNull();
});

test('13. invalid payload without event_id marks item permanently failed without gateway calls', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);

    $invalidItem = GoogleCalendarOutboxItem::create([
        'appointment_id' => $appointment->id,
        'operation' => GoogleCalendarOutboxOperation::Upsert,
        'status' => GoogleCalendarOutboxStatus::Pending,
        'idempotency_key' => 'invalid-key-test',
        'payload' => ['summary' => 'No event id'],
        'attempts' => 0,
        'available_at' => now(),
    ]);

    $claimed = $this->worker->claimNextEligible();
    expect($claimed->id)->toBe($invalidItem->id);

    $this->mockGateway->shouldNotReceive('getEvent');
    $this->mockGateway->shouldNotReceive('createEvent');

    $processed = $this->worker->process($claimed);
    expect($processed)->toBeFalse();

    $fresh = $invalidItem->fresh();
    expect($fresh->status)->toBe(GoogleCalendarOutboxStatus::Failed)
        ->and($fresh->last_error_code)->toBe('invalid_payload');
});
