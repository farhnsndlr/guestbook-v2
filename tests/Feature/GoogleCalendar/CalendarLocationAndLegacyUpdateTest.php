<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\GoogleCalendar\GoogleCalendarEventId;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarGatewayResult;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use App\Services\LeadershipCorrespondenceService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('assignment-letters');
    Appointment::created(function (Appointment $appointment): void {
        $file = UploadedFile::fake()->create('surat-tugas.pdf', 1, 'application/pdf');
        $path = $file->store('letters', 'assignment-letters');
        $appointment->assignmentLetter()->create(['file_path' => $path, 'file_name' => 'surat-tugas.pdf', 'file_size' => $file->getSize()]);
    });
    Config::set('google-calendar.enabled', true);
    Config::set('google-calendar.calendar_id', 'primary');

    app(RbacService::class)->syncRolesAndPermissions();

    $this->visitorUser = User::factory()->create(['email' => 'visitor.test@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'visitor.test@example.com',
    ]);
    $this->service = Service::factory()->create([
        'name' => 'Layanan Konsultasi Akademik',
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 60,
    ]);
    $this->team = presentServiceTeam($this->service);
    $this->staff = Staff::factory()->create();
    $this->team->memberships()->create(['staff_id' => $this->staff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $this->service->staff()->attach($this->staff->id);

    $this->workflow = app(AppointmentWorkflowService::class);
    $this->outboxService = app(GoogleCalendarOutboxService::class);
    $this->assignmentService = app(MeetingAssignmentService::class);
});

test('approval with empty location config falls back to mandated GC-6.3 location in snapshot and UI summary', function () {
    Config::set('google-calendar.location', '');

    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2)->setHour(10)->setMinute(0),
    ]);

    $this->workflow->approve($appointment);

    $appointment->refresh();

    // Snapshot has mandated location
    expect($appointment->calendar_location)->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($appointment->isCalendarReady())->toBeTrue()
        ->and($appointment->calendarSummary()['location'])->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($appointment->calendarSummary()['ready'])->toBeTrue();

    // Outbox item carries identical location and only PIC attendee
    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();
    expect($outbox->payload['location'])->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($outbox->payload['attendees'])->toHaveCount(1)
        ->and($outbox->payload['attendees'][0]['email'])->toBe($this->staff->resolveEmail());
});

test('leadership correspondence approval with empty location config also snapshots mandated location', function () {
    Config::set('google-calendar.location', '');

    $leadershipService = Service::factory()->create([
        'code' => 'KORESPONDENSI-LOC',
        'name' => 'Korespondensi Pimpinan Lokasi Mandat',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'default_duration_minutes' => 45,
    ]);
    $sekpriTeam = Team::factory()->create(['code' => 'SEKPRI', 'name' => 'Sekretariat Pimpinan', 'is_active' => true]);
    $leadershipService->teams()->attach($sekpriTeam->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $sekpriUser = User::factory()->create(['email' => 'sekpri.loc@ditdaya.test']);
    $sekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $sekpriStaff = Staff::factory()->create(['user_id' => $sekpriUser->id, 'email' => 'sekpri.loc@ditdaya.test', 'is_active' => true]);
    $sekpriTeam->activeStaff()->attach($sekpriStaff->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $sekpriStaff->services()->attach($leadershipService->id);

    $appointment = Appointment::factory()->for($this->visitor)->for($leadershipService)->create([
        'status' => 'Pending',
        'staff_id' => $sekpriStaff->id,
        'team_id' => $sekpriTeam->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(3)->setHour(9)->setMinute(0),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;
    app(LeadershipCorrespondenceService::class)->verify($correspondence, $sekpriUser, 'direktur.mandat@kemdiktisaintek.go.id');

    $this->workflow->approve($appointment);

    $appointment->refresh();
    expect($appointment->calendar_location)->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($appointment->isCalendarReady())->toBeTrue()
        ->and($appointment->calendarSummary()['location'])->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION);

    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();
    expect($outbox->payload['location'])->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($outbox->payload['attendees'])->toHaveCount(1)
        ->and($outbox->payload['attendees'][0]['email'])->toBe('direktur.mandat@kemdiktisaintek.go.id');
});

test('legacy event with visitor attendee is updated to PIC-only without creating duplicate event', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    $eventId = GoogleCalendarEventId::generate($appointment->id);

    // Persist an old payload separately; deployment must not rewrite stored outbox work.
    $oldItem = GoogleCalendarOutboxItem::create([
        'appointment_id' => $appointment->id,
        'operation' => GoogleCalendarOutboxOperation::Upsert,
        'status' => GoogleCalendarOutboxStatus::Completed,
        'idempotency_key' => 'legacy:'.$appointment->id,
        'payload' => ['event_id' => $eventId, 'location' => 'Lokasi Lama', 'attendees' => [['email' => 'visitor.test@example.com'], ['email' => $this->staff->resolveEmail()]]],
        'available_at' => now(),
    ]);
    $oldPayload = $oldItem->payload;

    // 1. Simulate legacy state: event on Google has visitor AND staff attendees
    $legacyAttendeesOnGoogle = [
        ['email' => 'visitor.test@example.com', 'responseStatus' => 'needsAction'],
        ['email' => $this->staff->resolveEmail(), 'responseStatus' => 'needsAction'],
    ];

    $mockGateway = Mockery::mock(GoogleCalendarGateway::class);

    // Initial check: legacy event exists on provider
    $mockGateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success([
            'id' => $eventId,
            'etag' => '"etag-legacy-1"',
            'status' => 'confirmed',
            'summary' => 'Janji Temu — Layanan Konsultasi Akademik',
            'location' => 'Lokasi Lama',
            'attendees' => $legacyAttendeesOnGoogle,
        ]));

    // Patch must send ONLY staff attendee and mandated GC-6.3 location; visitor attendee stripped
    $mockGateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(function (array $payload) {
            $attendees = collect($payload['attendees'])->pluck('email')->all();

            return $attendees === [$this->staff->resolveEmail()]
                && ! in_array('visitor.test@example.com', $attendees, true)
                && $payload['location'] === GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION;
        }), '"etag-legacy-1"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success([
            'id' => $eventId,
            'etag' => '"etag-updated-2"',
            'status' => 'confirmed',
        ]));

    $this->workflow->approve($appointment);

    $worker = new GoogleCalendarOutboxWorker($mockGateway);
    $item = $worker->claimNextEligible();

    expect($item)->not->toBeNull()
        ->and($item->payload['event_id'])->toBe($eventId)
        ->and($item->payload['attendees'])->toHaveCount(1)
        ->and($item->payload['attendees'][0]['email'])->toBe($this->staff->resolveEmail());

    $success = $worker->process($item);
    expect($success)->toBeTrue()
        ->and($oldItem->fresh()->payload)->toBe($oldPayload)
        ->and($item->id)->not->toBe($oldItem->id);

    // Verify mapping unchanged and no duplicate event
    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1)
        ->and(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->value('google_event_id'))->toBe($eventId);
});

test('unassignment on legacy event patches provider to empty attendees list', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staff->id,
        'team_id' => $this->team->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    $this->workflow->approve($appointment);
    $item1 = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();
    $item1->update(['status' => GoogleCalendarOutboxStatus::Completed]);

    $eventId = GoogleCalendarEventId::generate($appointment->id);

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // Unassign staff
    $this->assignmentService->unassign($appointment->fresh(), $admin, 'Petugas berhalangan');

    $unassignedItem = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('status', GoogleCalendarOutboxStatus::Pending)
        ->sole();

    expect($unassignedItem->payload['attendees'])->toBe([]);

    $mockGateway = Mockery::mock(GoogleCalendarGateway::class);
    $mockGateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success([
            'id' => $eventId,
            'etag' => '"etag-3"',
            'status' => 'confirmed',
        ]));

    $mockGateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(function (array $payload) {
            return $payload['attendees'] === [];
        }), '"etag-3"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $worker = new GoogleCalendarOutboxWorker($mockGateway);
    $claimed = $worker->claimNextEligible();
    expect($claimed)->not->toBeNull();

    $processed = $worker->process($claimed);
    expect($processed)->toBeTrue();

    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('director change patches legacy event with director only and preserves historical snapshot and payload', function () {
    Config::set('google-calendar.location', '');
    $secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $service = Service::factory()->create(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence, 'default_duration_minutes' => 30]);
    $appointment = Appointment::factory()->for($this->visitor)->for($service)->create([
        'status' => 'Approved',
        'scheduled_at' => '2026-11-25 10:00:00',
        'calendar_duration_minutes' => 30,
        'calendar_ends_at' => '2026-11-25 10:30:00',
        'calendar_location' => 'Lokasi Historis',
        'calendar_attendee_email' => 'visitor.test@example.com',
        'calendar_snapshotted_at' => now(),
    ]);
    $correspondence = $appointment->leadershipCorrespondence;
    $correspondence->update(['director_email' => 'old-director@example.test']);
    $eventId = GoogleCalendarEventId::generate($appointment->id);
    $mapping = AppointmentGoogleCalendarMapping::create([
        'appointment_id' => $appointment->id, 'calendar_id' => 'primary',
        'google_event_id' => $eventId, 'sync_status' => GoogleCalendarSyncStatus::Synced,
    ]);
    $oldPayload = ['event_id' => $eventId, 'location' => 'Lokasi Historis', 'attendees' => [['email' => 'visitor.test@example.com'], ['email' => 'old-director@example.test']]];
    $oldItem = GoogleCalendarOutboxItem::create([
        'appointment_id' => $appointment->id, 'operation' => GoogleCalendarOutboxOperation::Upsert,
        'status' => GoogleCalendarOutboxStatus::Completed, 'idempotency_key' => 'legacy:'.$appointment->id,
        'payload' => $oldPayload, 'available_at' => now(),
    ]);

    app(LeadershipCorrespondenceService::class)->updateDirectorEmail($correspondence, $secretary, 'new-director@example.test');
    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $gateway->shouldReceive('getEvent')->with($eventId)->once()->andReturn(GoogleCalendarGatewayResult::success([
        'id' => $eventId, 'etag' => 'legacy-etag', 'attendees' => $oldPayload['attendees'],
    ]));
    $gateway->shouldNotReceive('createEvent');
    $gateway->shouldReceive('patchEvent')->with($eventId, Mockery::on(fn (array $payload): bool => $payload['attendees'] === [['email' => 'new-director@example.test']]
        && $payload['location'] === GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION
    ), 'legacy-etag')->once()->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId]));
    $worker = new GoogleCalendarOutboxWorker($gateway);
    expect($worker->process($worker->claimNextEligible()))->toBeTrue()
        ->and($appointment->fresh()->calendar_location)->toBe('Lokasi Historis')
        ->and($appointment->fresh()->calendarSummary()['location'])->toBe('Lokasi Historis')
        ->and($oldItem->fresh()->payload)->toBe($oldPayload)
        ->and($mapping->fresh()->google_event_id)->toBe($eventId)
        ->and(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('late director selection creates initial snapshot with mandated location despite empty configuration', function () {
    Config::set('google-calendar.location', '');
    $secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $service = Service::factory()->create(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence, 'default_duration_minutes' => 30]);
    $appointment = Appointment::factory()->for($this->visitor)->for($service)->create([
        'status' => 'Approved', 'scheduled_at' => '2026-11-25 10:00:00',
        'calendar_snapshotted_at' => null, 'calendar_location' => null,
    ]);
    app(LeadershipCorrespondenceService::class)->updateDirectorEmail($appointment->leadershipCorrespondence, $secretary, 'director@example.test');
    $appointment->refresh();
    $item = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();
    expect($appointment->isCalendarReady())->toBeTrue()
        ->and($appointment->calendar_location)->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($appointment->calendarSummary()['location'])->toBe($item->payload['location'])
        ->and($item->payload['attendees'])->toBe([['email' => 'director@example.test']]);
});
