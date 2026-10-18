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
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarGatewayResult;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Config::set('google-calendar.enabled', true);
    Config::set('google-calendar.calendar_id', 'primary');
    Config::set('google-calendar.location', 'Ruang Rapat Utama');
    Storage::fake('assignment-letters');

    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->visitorUser = User::factory()->create(['email' => 'visitor.reassign@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'visitor.reassign@example.com',
    ]);

    $this->service = Service::factory()->create([
        'name' => 'Layanan Konsultasi Publik',
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 60,
    ]);

    $this->team = Team::factory()->create(['name' => 'Tim Kerja A', 'is_active' => true]);
    $this->service->teams()->attach($this->team->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    // Staff A
    $userA = User::factory()->create(['email' => 'staff.a@ditdaya.kemdiktisaintek.go.id']);
    $userA->assignRole(RoleName::STAFF->value);
    $this->staffA = Staff::factory()->create([
        'user_id' => $userA->id,
        'name' => 'Pegawai A',
        'email' => 'staff.a@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $this->team->activeStaff()->attach($this->staffA->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $this->staffA->services()->attach($this->service->id);

    // Staff B
    $userB = User::factory()->create(['email' => 'staff.b@ditdaya.kemdiktisaintek.go.id']);
    $userB->assignRole(RoleName::STAFF->value);
    $this->staffB = Staff::factory()->create([
        'user_id' => $userB->id,
        'name' => 'Pegawai B',
        'email' => 'staff.b@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $this->team->activeStaff()->attach($this->staffB->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $this->staffB->services()->attach($this->service->id);

    $this->workflow = app(AppointmentWorkflowService::class);
    $this->assignmentService = app(MeetingAssignmentService::class);
    $this->outboxService = app(GoogleCalendarOutboxService::class);
});

function attachReassignmentLetter(Appointment $appointment): void
{
    $path = "letters/{$appointment->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'pdf content for assignment letter');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 2048,
    ]);
}

test('approved appointment staff reassignment triggers new outbox item even when scheduled_at is unchanged', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffA->id,
        'team_id' => $this->team->id,
        'assigned_by' => $this->frontOffice->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachReassignmentLetter($appointment);
    $this->workflow->approve($appointment);

    $initialOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->sole();

    expect($initialOutbox->status)->toBe(GoogleCalendarOutboxStatus::Pending);
    $initialAttendees = collect($initialOutbox->payload['attendees'])->pluck('email')->all();
    expect($initialAttendees)->toHaveCount(1)
        ->and($initialAttendees)->toContain('staff.a@ditdaya.kemdiktisaintek.go.id')
        ->and($initialAttendees)->not->toContain('visitor.reassign@example.com')
        ->and($initialAttendees)->not->toContain('staff.b@ditdaya.kemdiktisaintek.go.id');

    // Reassign to Staff B without changing scheduled_at
    $this->assignmentService->assign($appointment->fresh(), $this->team, $this->staffB, $this->frontOffice, 'Delegasi pergantian petugas');

    $outboxItems = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->orderBy('created_at')
        ->get();

    expect($outboxItems)->toHaveCount(2);

    $supersededItem = $outboxItems[0];
    $latestItem = $outboxItems[1];

    expect($supersededItem->status)->toBe(GoogleCalendarOutboxStatus::Superseded)
        ->and($latestItem->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($latestItem->idempotency_key)->not->toBe($supersededItem->idempotency_key);

    $latestAttendees = collect($latestItem->payload['attendees'])->pluck('email')->all();
    expect($latestAttendees)->toHaveCount(1)
        ->and($latestAttendees)->toContain('staff.b@ditdaya.kemdiktisaintek.go.id')
        ->and($latestAttendees)->not->toContain('visitor.reassign@example.com')
        ->and($latestAttendees)->not->toContain('staff.a@ditdaya.kemdiktisaintek.go.id');

    // Scheduled at remains preserved; payload overrides location to GC-6.3 mandate
    expect($latestItem->payload['scheduled_at'])->toBe($supersededItem->payload['scheduled_at'])
        ->and($latestItem->payload['location'])->toBe('Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270');
});

test('reassignment back to previous pic creates new distinct outbox item and is not trapped by old key', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffA->id,
        'team_id' => $this->team->id,
        'assigned_by' => $this->frontOffice->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachReassignmentLetter($appointment);
    $this->workflow->approve($appointment);

    // Initial item completed by worker
    $item1 = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();
    $item1->update(['status' => GoogleCalendarOutboxStatus::Completed]);

    // Reassign to Staff B
    $this->assignmentService->assign($appointment->fresh(), $this->team, $this->staffB, $this->frontOffice, 'Tukar tugas ke B');
    $item2 = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('status', GoogleCalendarOutboxStatus::Pending)
        ->sole();
    $item2->update(['status' => GoogleCalendarOutboxStatus::Completed]);

    // Reassign BACK to Staff A
    $this->assignmentService->assign($appointment->fresh(), $this->team, $this->staffA, $this->frontOffice, 'Kembali ke penanggung jawab awal A');

    $item3 = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('status', GoogleCalendarOutboxStatus::Pending)
        ->sole();

    expect($item3->id)->not->toBe($item1->id)
        ->and($item3->id)->not->toBe($item2->id)
        ->and($item3->idempotency_key)->not->toBe($item1->idempotency_key)
        ->and($item3->idempotency_key)->not->toBe($item2->idempotency_key);

    $attendees3 = collect($item3->payload['attendees'])->pluck('email')->all();
    expect($attendees3)->toHaveCount(1)
        ->and($attendees3)->toContain('staff.a@ditdaya.kemdiktisaintek.go.id')
        ->and($attendees3)->not->toContain('visitor.reassign@example.com')
        ->and($attendees3)->not->toContain('staff.b@ditdaya.kemdiktisaintek.go.id');
});

test('unassigning staff on approved appointment creates outbox item with no attendees', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffA->id,
        'team_id' => $this->team->id,
        'assigned_by' => $this->frontOffice->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachReassignmentLetter($appointment);
    $this->workflow->approve($appointment);

    $firstItem = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();

    // Unassign staff
    $this->assignmentService->unassign($appointment->fresh(), $this->frontOffice, 'Petugas berhalangan hadir');

    $unassignedItem = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('status', GoogleCalendarOutboxStatus::Pending)
        ->sole();

    expect($firstItem->fresh()->status)->toBe(GoogleCalendarOutboxStatus::Superseded);

    $attendees = collect($unassignedItem->payload['attendees'])->pluck('email')->all();
    expect($attendees)->toHaveCount(0)
        ->and($attendees)->not->toContain('visitor.reassign@example.com')
        ->and($attendees)->not->toContain('staff.a@ditdaya.kemdiktisaintek.go.id')
        ->and($attendees)->not->toContain('staff.b@ditdaya.kemdiktisaintek.go.id');
});

test('identical duplicate reassignment call produces no duplicate outbox items', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffA->id,
        'team_id' => $this->team->id,
        'assigned_by' => $this->frontOffice->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachReassignmentLetter($appointment);
    $this->workflow->approve($appointment);

    $this->assignmentService->assign($appointment->fresh(), $this->team, $this->staffB, $this->frontOffice, 'Ganti petugas');

    $totalBefore = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count();

    // Redundant queueUpsert invocations on same fresh state
    $item1 = $this->outboxService->queueUpsert($appointment->fresh(['service', 'staff.user', 'visitor.user']));
    $item2 = $this->outboxService->queueUpsert($appointment->fresh(['service', 'staff.user', 'visitor.user']));

    $totalAfter = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count();

    expect($totalAfter)->toBe($totalBefore)
        ->and($item1->id)->toBe($item2->id);
});

test('worker processes reassignment upsert by patching existing event without creating duplicate', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffA->id,
        'team_id' => $this->team->id,
        'assigned_by' => $this->frontOffice->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachReassignmentLetter($appointment);
    $this->workflow->approve($appointment);

    $eventId = GoogleCalendarEventId::generate($appointment->id);
    $gateway = Mockery::mock(GoogleCalendarGateway::class);

    // Initial worker run: event does not exist yet -> createEvent
    $gateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Event not found'));

    $gateway->shouldReceive('createEvent')
        ->with($eventId, Mockery::on(function ($payload) {
            $emails = collect($payload['attendees'])->pluck('email')->all();

            return in_array('staff.a@ditdaya.kemdiktisaintek.go.id', $emails, true)
                && ! in_array('visitor.reassign@example.com', $emails, true);
        }))
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $worker = new GoogleCalendarOutboxWorker($gateway);
    $claimed1 = $worker->claimNextEligible();
    expect($claimed1)->not->toBeNull();
    $processed1 = $worker->process($claimed1);
    expect($processed1)->toBeTrue();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Synced)
        ->and($mapping->google_event_id)->toBe($eventId);

    // Reassign to Staff B
    $this->assignmentService->assign($appointment->fresh(), $this->team, $this->staffB, $this->frontOffice, 'Ganti ke B');

    // Second worker run: event already exists -> patchEvent with new payload
    $gateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'etag' => '"etag-123"', 'status' => 'confirmed']));

    $gateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(function ($payload) {
            $emails = collect($payload['attendees'])->pluck('email')->all();

            return in_array('staff.b@ditdaya.kemdiktisaintek.go.id', $emails, true)
                && ! in_array('visitor.reassign@example.com', $emails, true)
                && ! in_array('staff.a@ditdaya.kemdiktisaintek.go.id', $emails, true);
        }), '"etag-123"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $claimed2 = $worker->claimNextEligible();
    expect($claimed2)->not->toBeNull();
    $processed2 = $worker->process($claimed2);
    expect($processed2)->toBeTrue();

    // Verify mapping was updated without creating duplicate mappings
    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1)
        ->and($mapping->fresh()->sync_status)->toBe(GoogleCalendarSyncStatus::Synced)
        ->and($mapping->fresh()->google_event_id)->toBe($eventId);
});

test('ineligible leadership appointment reassignment creates no outbox items', function () {
    $leadershipService = Service::factory()->create([
        'code' => 'KORESPONDENSI-TEST',
        'name' => 'Korespondensi Pimpinan Test Unique',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
    ]);

    $teamSekpri = Team::factory()->create(['code' => 'SEKPRI', 'name' => 'Sekretariat Pimpinan', 'is_active' => true]);
    $leadershipService->teams()->attach($teamSekpri->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $userSekpri = User::factory()->create(['email' => 'sekpri@ditdaya.kemdiktisaintek.go.id']);
    $userSekpri->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $staffSekpri = Staff::factory()->create([
        'user_id' => $userSekpri->id,
        'email' => 'sekpri@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $teamSekpri->activeStaff()->attach($staffSekpri->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $staffSekpri->services()->attach($leadershipService->id);

    $appointment = Appointment::factory()->for($this->visitor)->for($leadershipService)->create([
        'status' => 'Pending',
        'staff_id' => $staffSekpri->id,
        'team_id' => $teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);

    $item = $this->outboxService->queueUpsert($appointment);
    expect($item)->toBeNull()
        ->and(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(0)
        ->and(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(0);
});

test('active worker lease claim is invalidated when appointment is concurrently reassigned', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffA->id,
        'team_id' => $this->team->id,
        'assigned_by' => $this->frontOffice->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    attachReassignmentLetter($appointment);
    $this->workflow->approve($appointment);

    $initialOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->sole();

    // Simulate worker claiming the initial item
    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $worker = new GoogleCalendarOutboxWorker($gateway);
    $claimed = $worker->claimNextEligible();

    expect($claimed->status)->toBe(GoogleCalendarOutboxStatus::Processing);

    // Concurrently reassign to Staff B before worker commits
    $this->assignmentService->assign($appointment->fresh(), $this->team, $this->staffB, $this->frontOffice, 'Pergantian concurrent');

    // Verify initial item was superseded and claim cleared
    $initialFresh = $initialOutbox->fresh();
    expect($initialFresh->status)->toBe(GoogleCalendarOutboxStatus::Superseded)
        ->and($initialFresh->claim_token)->toBeNull();

    // Verify worker's post-execution fencing rejects commit
    $staleCommitHandled = $worker->process($claimed);
    expect($staleCommitHandled)->toBeFalse();
});
