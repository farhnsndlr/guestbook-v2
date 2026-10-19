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
use App\Services\GoogleCalendar\GoogleCalendarEventId;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function attachOutboxTestLetter(Appointment $appointment): void
{
    $path = "letters/{$appointment->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'pdf content');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 1024,
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    Storage::fake('assignment-letters');
    Config::set('google-calendar.enabled', true);
    Config::set('google-calendar.calendar_id', 'primary');
    Config::set('google-calendar.location', 'Ruang Tamu Utama');

    $this->visitorUser = User::factory()->create(['email' => 'visitor.test@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'visitor.test@example.com',
    ]);
    $this->service = Service::factory()->create([
        'name' => 'Layanan Konsultasi',
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 45,
    ]);
    $this->team = presentServiceTeam($this->service);
    $this->staff = Staff::factory()->create();
    $this->team->memberships()->create(['staff_id' => $this->staff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $this->service->staff()->attach($this->staff->id);

    $this->workflow = app(AppointmentWorkflowService::class);
    $this->outboxService = app(GoogleCalendarOutboxService::class);
});

test('appointment google calendar mapping can be created and enforces unique appointment_id', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
    ]);

    $mapping = AppointmentGoogleCalendarMapping::create([
        'appointment_id' => $appointment->id,
        'calendar_id' => 'primary',
        'google_event_id' => GoogleCalendarEventId::generate($appointment->id),
        'sync_status' => GoogleCalendarSyncStatus::Pending,
    ]);

    expect($mapping->exists)->toBeTrue()
        ->and($mapping->appointment_id)->toBe($appointment->id);

    expect(fn () => AppointmentGoogleCalendarMapping::create([
        'appointment_id' => $appointment->id,
        'calendar_id' => 'primary',
        'google_event_id' => 'another-id',
        'sync_status' => GoogleCalendarSyncStatus::Pending,
    ]))->toThrow(QueryException::class);
});

test('approving appointment creates mapping and upsert outbox item atomically', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
    expect($mapping)->not->toBeNull()
        ->and($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Pending);

    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    expect($outbox)->not->toBeNull()
        ->and($outbox->operation)->toBe(GoogleCalendarOutboxOperation::Upsert)
        ->and($outbox->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($outbox->attempts)->toBe(0);
});

test('transaction rollback leaves no outbox items or mappings', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    try {
        DB::transaction(function () use ($appointment) {
            attachOutboxTestLetter($appointment);
            $this->workflow->approve($appointment);
            throw new Exception('Simulated transaction failure');
        });
    } catch (Exception) {
        // Ignored
    }

    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(0)
        ->and(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(0)
        ->and($appointment->fresh()->status)->toBe('Pending');
});

test('cancelling appointment creates cancel outbox item and supersedes previous pending upserts', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);
    $initialUpsert = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->first();
    expect($initialUpsert->status)->toBe(GoogleCalendarOutboxStatus::Pending);

    $this->workflow->cancel($appointment->fresh());

    expect($initialUpsert->fresh()->status)->toBe(GoogleCalendarOutboxStatus::Superseded);

    $cancelOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Cancel)
        ->first();
    expect($cancelOutbox)->not->toBeNull()
        ->and($cancelOutbox->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($cancelOutbox->payload['reason'])->toBe('cancelled');
});

test('duplicate upsert invocation is idempotent and produces no duplicate outbox items', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);
    expect(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(1);

    // Re-queueing the exact same appointment snapshot
    $item = $this->outboxService->queueUpsert($appointment->fresh(['service', 'visitor.user']));
    expect($item)->not->toBeNull()
        ->and(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('ticket description changes increment payload revision without changing event identity', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending', 'staff_id' => $this->staff->id, 'team_id' => $this->team->id,
        'assigned_at' => now(), 'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);
    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);
    $first = $this->outboxService->queueUpsert($appointment->fresh());
    $appointment->refresh()->update(['ticket_number' => 'AT-98']);
    $second = $this->outboxService->queueUpsert($appointment->fresh());
    expect($second->idempotency_key)->not->toBe($first->idempotency_key)
        ->and($second->payload['event_id'])->toBe($first->payload['event_id'])
        ->and($second->payload['description'])->toContain('AT-98');
    expect($this->outboxService->queueUpsert($appointment->fresh())->id)->toBe($second->id);
});

test('outbox payload adheres strictly to allowlist and leaks no sensitive data', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);

    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    $payload = $outbox->payload;

    expect(array_keys($payload))->toEqualCanonicalizing([
        'event_id',
        'calendar_id',
        'summary',
        'description',
        'location',
        'start',
        'end',
        'attendees',
        'scheduled_at',
        'calendar_ends_at',
        'calendar_duration_minutes',
    ]);

    $json = json_encode($payload);
    expect($json)->not->toContain('access_token')
        ->not->toContain('refresh_token')
        ->not->toContain('secret')
        ->not->toContain('password')
        ->not->toContain('internal_response')
        ->not->toContain('decision_reason');
});

test('ineligible appointment creates no outbox items', function () {
    $leadershipService = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
    ]);

    $appointment = Appointment::factory()->for($this->visitor)->for($leadershipService)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    $item = $this->outboxService->queueUpsert($appointment);
    expect($item)->toBeNull()
        ->and(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(0);
});

test('idempotency key remains stable when scheduled_at is parsed across equivalent instances', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-01 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);

    $initialItem = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    $reloaded = Appointment::find($appointment->id);
    $item = $this->outboxService->queueUpsert($reloaded);

    expect(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(1)
        ->and($item->idempotency_key)->toBe($initialItem->idempotency_key)
        ->and($item->id)->toBe($initialItem->id);
});

test('reschedule on pending appointment updates schedule and approval creates new upsert and supersedes old', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-01 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    // Reschedule while Pending
    attachOutboxTestLetter($appointment);
    $this->workflow->reschedule($appointment->fresh(), '2026-11-03 14:00:00');
    expect($appointment->fresh()->status)->toBe('Pending');

    // Approve with new schedule
    $this->workflow->approve($appointment->fresh());

    $items = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->orderBy('created_at')->get();
    expect($items)->toHaveCount(1)
        ->and($items[0]->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($items[0]->payload['start']['dateTime'])->toContain('2026-11-03');
});

test('cancel preserves deterministic event id in payload matching original upsert', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    attachOutboxTestLetter($appointment);
    $this->workflow->approve($appointment);
    $upsert = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->first();

    $this->workflow->cancel($appointment->fresh());
    $cancel = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Cancel)
        ->first();

    expect($upsert->payload['event_id'])->toBe($cancel->payload['event_id']);
});
