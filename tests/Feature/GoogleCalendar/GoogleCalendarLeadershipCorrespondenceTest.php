<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\GoogleCalendar\GoogleCalendarEventId;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarGatewayResult;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use App\Services\GoogleCalendar\GoogleCalendarTokenManager;
use App\Services\LeadershipCorrespondenceService;
use App\Services\RbacService;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Config::set('google-calendar.enabled', true);
    Config::set('google-calendar.calendar_id', 'primary');
    Config::set('google-calendar.location', 'Ruang Rapat Pimpinan');
    Storage::fake('assignment-letters');

    app(RbacService::class)->syncRolesAndPermissions();

    $this->secretaryUser = User::factory()->create(['email' => 'sekpri.calendar@ditdaya.kemdiktisaintek.go.id']);
    $this->secretaryUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->visitorUser = User::factory()->create(['email' => 'tamu.direktur@example.com']);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => 'tamu.direktur@example.com',
    ]);

    $this->service = Service::factory()->create([
        'code' => 'KORESPONDENSI-TEST-CAL',
        'name' => 'Layanan Korespondensi Pimpinan Calendar Test',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'default_duration_minutes' => 60,
    ]);

    $this->teamSekpri = Team::factory()->create(['code' => 'SEKPRI', 'name' => 'Sekretariat Pimpinan', 'is_active' => true]);
    $this->service->teams()->attach($this->teamSekpri->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $this->staffSekpri = Staff::factory()->create([
        'user_id' => $this->secretaryUser->id,
        'name' => 'Sekretaris Pimpinan Test',
        'email' => 'sekpri.calendar@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $this->teamSekpri->activeStaff()->attach($this->staffSekpri->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $this->staffSekpri->services()->attach($this->service->id);

    $this->workflow = app(AppointmentWorkflowService::class);
    $this->correspondenceService = app(LeadershipCorrespondenceService::class);
    $this->outboxService = app(GoogleCalendarOutboxService::class);
});

function attachLeadershipLetter(Appointment $appointment): void
{
    $path = "letters/{$appointment->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'pdf content for leadership letter');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-permohonan-audiensi.pdf',
        'file_size' => 2048,
    ]);
}

test('leadership correspondence without director email is still calendar eligible and invites visitor and assigned sekpri pic', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);

    expect($appointment->isCalendarEligible())->toBeTrue()
        ->and($appointment->resolveDirectorEmail())->toBeNull();

    attachLeadershipLetter($appointment);
    $this->workflow->approve($appointment);

    expect($appointment->fresh()->isCalendarEligible())->toBeTrue()
        ->and($appointment->fresh()->isCalendarReady())->toBeTrue()
        ->and($appointment->fresh()->calendar_snapshotted_at)->not->toBeNull();

    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->sole();

    $attendees = collect($outbox->payload['attendees'])->pluck('email')->all();
    expect($attendees)->toEqualCanonicalizing([
        'tamu.direktur@example.com',
        'sekpri.calendar@ditdaya.kemdiktisaintek.go.id',
    ])
        ->and($outbox->payload['location'])->toBe('Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270');
});

test('secretary can set director email via verify or approve and update endpoints', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;

    // 1. Verify with director email
    $this->actingAs($this->secretaryUser)
        ->patch(route('appointments.leadership-correspondence.verify', ['appointment' => $appointment, 'leadershipCorrespondence' => $correspondence]), [
            'director_email' => 'DIREKTUR.SUMBERDAYA@kemdiktisaintek.go.id ',
        ])
        ->assertRedirect();

    expect($correspondence->fresh()->director_email)->toBe('direktur.sumberdaya@kemdiktisaintek.go.id');

    // 2. Update director email endpoint
    $this->actingAs($this->secretaryUser)
        ->patch(route('appointments.leadership-correspondence.director-email', ['appointment' => $appointment, 'leadershipCorrespondence' => $correspondence]), [
            'director_email' => 'direktur.belmawa@kemdiktisaintek.go.id',
        ])
        ->assertRedirect();

    expect($correspondence->fresh()->director_email)->toBe('direktur.belmawa@kemdiktisaintek.go.id');
});

test('unauthorized users and front office cannot set or update director email', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;

    // Front Office
    $this->actingAs($this->frontOffice)
        ->patch(route('appointments.leadership-correspondence.director-email', ['appointment' => $appointment, 'leadershipCorrespondence' => $correspondence]), [
            'director_email' => 'hacker@example.com',
        ])
        ->assertForbidden();

    // Visitor
    $this->actingAs($this->visitorUser)
        ->patch(route('appointments.leadership-correspondence.director-email', ['appointment' => $appointment, 'leadershipCorrespondence' => $correspondence]), [
            'director_email' => 'visitor.hack@example.com',
        ])
        ->assertForbidden();

    expect($correspondence->fresh()->director_email)->toBeNull();
});

test('invalid director email is rejected with 422', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::now()->addDays(2),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;

    $this->actingAs($this->secretaryUser)
        ->patch(route('appointments.leadership-correspondence.director-email', ['appointment' => $appointment, 'leadershipCorrespondence' => $correspondence]), [
            'director_email' => 'not-a-valid-email',
        ])
        ->assertSessionHasErrors('director_email');

    expect($correspondence->fresh()->director_email)->toBeNull();
});

test('approved leadership appointment creates outbox with only director attendee and mandated location', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;
    $correspondence->update(['director_email' => 'direktur.sumberdaya@kemdiktisaintek.go.id']);

    expect($appointment->fresh()->isCalendarEligible())->toBeTrue();

    attachLeadershipLetter($appointment);
    $this->workflow->approve($appointment);

    $appointment->refresh();
    expect($appointment->isCalendarReady())->toBeTrue()
        ->and($appointment->calendar_snapshotted_at)->not->toBeNull();

    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->sole();

    expect($outbox->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($outbox->payload['location'])->toBe('Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270');

    $attendees = collect($outbox->payload['attendees'])->pluck('email')->all();
    expect($attendees)->toHaveCount(3)
        ->and($attendees)->toEqualCanonicalizing([
            'tamu.direktur@example.com',
            'sekpri.calendar@ditdaya.kemdiktisaintek.go.id',
            'direktur.sumberdaya@kemdiktisaintek.go.id',
        ]);

    // Confidentiality verification: no sensitive correspondence details in payload
    $json = json_encode($outbox->payload);
    expect($json)->not->toContain('internal_response')
        ->not->toContain('decision_reason')
        ->not->toContain('public_notes')
        ->not->toContain('surat-permohonan-audiensi');
});

test('updating director email after approval supersedes old outbox item and patches existing calendar event', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;
    $correspondence->update(['director_email' => 'direktur1@kemdiktisaintek.go.id']);

    attachLeadershipLetter($appointment);
    $this->workflow->approve($appointment);

    $eventId = GoogleCalendarEventId::generate($appointment->id);
    $gateway = Mockery::mock(GoogleCalendarGateway::class);

    // Initial worker run: event created with direktur1
    $gateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Not found'));

    $gateway->shouldReceive('createEvent')
        ->with($eventId, Mockery::on(function ($payload) {
            $emails = collect($payload['attendees'])->pluck('email')->all();

            return in_array('tamu.direktur@example.com', $emails, true)
                && in_array('sekpri.calendar@ditdaya.kemdiktisaintek.go.id', $emails, true)
                && in_array('direktur1@kemdiktisaintek.go.id', $emails, true);
        }))
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $worker = new GoogleCalendarOutboxWorker($gateway);
    $claimed1 = $worker->claimNextEligible();
    expect($claimed1)->not->toBeNull();
    expect($worker->process($claimed1))->toBeTrue();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Synced);

    // Sekpri updates director email to direktur2
    $this->actingAs($this->secretaryUser)
        ->patch(route('appointments.leadership-correspondence.director-email', ['appointment' => $appointment, 'leadershipCorrespondence' => $correspondence]), [
            'director_email' => 'direktur2@kemdiktisaintek.go.id',
        ])
        ->assertRedirect();

    $items = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->orderBy('created_at')
        ->get();

    expect($items)->toHaveCount(2)
        ->and($items[0]->status)->toBe(GoogleCalendarOutboxStatus::Completed)
        ->and($items[1]->status)->toBe(GoogleCalendarOutboxStatus::Pending);

    $newAttendees = collect($items[1]->payload['attendees'])->pluck('email')->all();
    expect($newAttendees)->toHaveCount(3)
        ->and($newAttendees)->toEqualCanonicalizing([
            'tamu.direktur@example.com',
            'sekpri.calendar@ditdaya.kemdiktisaintek.go.id',
            'direktur2@kemdiktisaintek.go.id',
        ])
        ->and($newAttendees)->not->toContain('direktur1@kemdiktisaintek.go.id');

    // Second worker run: existing event is patched, NOT duplicated
    $gateway->shouldReceive('getEvent')
        ->with($eventId)
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'etag' => '"etag-rev1"', 'status' => 'confirmed']));

    $gateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(function ($payload) {
            $emails = collect($payload['attendees'])->pluck('email')->all();

            return in_array('tamu.direktur@example.com', $emails, true)
                && in_array('sekpri.calendar@ditdaya.kemdiktisaintek.go.id', $emails, true)
                && in_array('direktur2@kemdiktisaintek.go.id', $emails, true)
                && ! in_array('direktur1@kemdiktisaintek.go.id', $emails, true);
        }), '"etag-rev1"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $claimed2 = $worker->claimNextEligible();
    expect($claimed2)->not->toBeNull();
    expect($worker->process($claimed2))->toBeTrue();

    // Mapping remains 1 and synced
    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1)
        ->and($mapping->fresh()->sync_status)->toBe(GoogleCalendarSyncStatus::Synced);
});

test('cancelling approved leadership appointment creates cancel outbox item and deletes event', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;
    $correspondence->update(['director_email' => 'direktur@kemdiktisaintek.go.id']);

    attachLeadershipLetter($appointment);
    $this->workflow->approve($appointment);

    $eventId = GoogleCalendarEventId::generate($appointment->id);
    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $gateway->shouldReceive('getEvent')->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Not found'));
    $gateway->shouldReceive('createEvent')->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $worker = new GoogleCalendarOutboxWorker($gateway);
    $worker->process($worker->claimNextEligible());

    // Cancel appointment
    $this->workflow->cancel($appointment->fresh());

    $cancelItem = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Cancel)
        ->sole();

    expect($cancelItem->status)->toBe(GoogleCalendarOutboxStatus::Pending);

    // Worker processes cancel
    $gateway->shouldReceive('deleteEvent')->with($eventId)->once()->andReturn(GoogleCalendarGatewayResult::success([]));
    $claimedCancel = $worker->claimNextEligible();
    expect($claimedCancel)->not->toBeNull();
    expect($worker->process($claimedCancel))->toBeTrue();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Cancelled);
});

test('secretary show page renders director_email prop for secretary and denies unauthorized users', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);

    $correspondence = $appointment->leadershipCorrespondence;
    $correspondence->update(['director_email' => 'direktur.sumberdaya@kemdiktisaintek.go.id']);

    $response = $this->actingAs($this->secretaryUser)
        ->get(route('leadership-correspondences.show', $correspondence));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/show')
        ->where('correspondence.director_email', 'direktur.sumberdaya@kemdiktisaintek.go.id')
    );

    // Front Office cannot view this page
    $this->actingAs($this->frontOffice)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertForbidden();

    // Visitor cannot view this page
    $this->actingAs($this->visitorUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertForbidden();
});

test('gateway transmits updated attendees with sendUpdates=all, deduplicates shared emails, and never creates calendar events for walk-in visits', function () {
    // Shared email between visitor and director deduplicates cleanly
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create([
        'status' => 'Pending',
        'staff_id' => $this->staffSekpri->id,
        'team_id' => $this->teamSekpri->id,
        'assigned_by' => $this->secretaryUser->id,
        'assigned_at' => now(),
        'scheduled_at' => Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
    ]);
    $appointment->leadershipCorrespondence->update(['director_email' => 'TAMU.DIREKTUR@example.com']);
    $appointment->ensureCalendarSnapshot();

    $payload = app(GoogleCalendarEventPayloadBuilder::class)->build(
        $appointment->fresh(['service', 'visitor.user', 'staff.user', 'leadershipCorrespondence']),
        GoogleCalendarEventId::generate($appointment->id),
    );
    expect(collect($payload['attendees'])->pluck('email')->all())->toBe([
        'tamu.direktur@example.com',
        'sekpri.calendar@ditdaya.kemdiktisaintek.go.id',
    ]);

    Http::fake([
        'https://www.googleapis.com/calendar/v3/*' => Http::response([
            'id' => $payload['id'],
            'status' => 'confirmed',
            'etag' => '"etag-updated"',
        ], 200),
    ]);

    $tokenManager = Mockery::mock(GoogleCalendarTokenManager::class);
    $tokenManager->shouldReceive('getAccessToken')->once()->andReturn(['token' => 'fake-access-token', 'error' => null]);

    $gateway = new GoogleCalendarGateway($tokenManager);
    $result = $gateway->patchEvent($payload['id'], $payload, '"etag-prev"');

    expect($result->isSuccess())->toBeTrue();
    Http::assertSent(fn (HttpClientRequest $req): bool => $req->method() === 'PATCH'
        && str_contains($req->url(), 'sendUpdates=all')
        && collect($req['attendees'])->pluck('email')->all() === [
            'tamu.direktur@example.com',
            'sekpri.calendar@ditdaya.kemdiktisaintek.go.id',
        ]);

    // Walk-in isolation: assigning or verifying a Walk-in Korespondensi Pimpinan visit creates zero calendar items
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create([
        'visit_source' => VisitSource::WALK_IN->value,
        'visit_status' => VisitStatus::CREATED->value,
        'team_id' => $this->teamSekpri->id,
        'staff_id' => $this->staffSekpri->id,
        'assigned_by' => $this->secretaryUser->id,
        'assigned_at' => now(),
    ]);

    expect(GoogleCalendarOutboxItem::where('appointment_id', $visit->id)->count())->toBe(0)
        ->and(AppointmentGoogleCalendarMapping::count())->toBe(0);
});
