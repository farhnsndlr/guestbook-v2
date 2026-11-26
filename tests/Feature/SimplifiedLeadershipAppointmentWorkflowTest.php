<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\GoogleCalendar\GoogleCalendarEventId;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarGatewayResult;
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use App\Services\GoogleCalendar\GoogleCalendarReconciliationService;
use App\Services\RbacService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'google-calendar.enabled' => true,
        'google-calendar.calendar_id' => 'sekretariat@ditdaya.kemdiktisaintek.go.id',
        'google-calendar.organizer_email' => 'sekretariat@ditdaya.kemdiktisaintek.go.id',
    ]);

    Storage::fake('assignment-letters');
    Mail::fake();

    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
        RolePermissionSeeder::class,
        LeadershipServiceSeeder::class,
    ]);
    app(RbacService::class)->syncRolesAndPermissions();

    $this->service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $this->teamSekpri = Team::where('code', 'SEKPRI')->sole();

    $this->sekpriUser = User::factory()->create([
        'name' => 'Sekpri PIC Utama',
        'email' => 'sekpri.pic@ditdaya.kemdiktisaintek.go.id',
        'email_verified_at' => now(),
    ]);
    $this->sekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->sekpriStaff = Staff::factory()->create([
        'user_id' => $this->sekpriUser->id,
        'name' => 'Sekpri PIC Utama',
        'email' => 'sekpri.pic@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $this->teamSekpri->staff()->attach($this->sekpriStaff->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'is_leader' => true,
        'joined_at' => now(),
    ]);
    $this->service->forceFill(['owner_team_id' => $this->teamSekpri->id])->save();
    $this->sekpriStaff->services()->attach($this->service->id);

    $this->otherSekpriUser = User::factory()->create([
        'name' => 'Sekpri Non-PIC',
        'email' => 'sekpri.other@ditdaya.kemdiktisaintek.go.id',
        'email_verified_at' => now(),
    ]);
    $this->otherSekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->otherSekpriStaff = Staff::factory()->create([
        'user_id' => $this->otherSekpriUser->id,
        'name' => 'Sekpri Non-PIC',
        'email' => 'sekpri.other@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $this->teamSekpri->staff()->attach($this->otherSekpriStaff->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $this->otherSekpriStaff->services()->attach($this->service->id);

    $this->visitorUser = User::factory()->create([
        'name' => 'Pemohon Audiensi',
        'email' => 'pemohon@kampus.ac.id',
        'email_verified_at' => now(),
    ]);
    $this->visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'name' => 'Pemohon Audiensi',
        'email' => 'pemohon@kampus.ac.id',
        'phone' => '081234567890',
        'institution_name' => 'Universitas Nusantara',
        'identification_number' => '3201010101010001',
    ]);
});

function nextWeekdaySchedule(int $daysAhead = 3, int $hour = 10): string
{
    $dt = Carbon::now('Asia/Jakarta')->addDays($daysAhead)->setTime($hour, 0);
    while ($dt->isWeekend()) {
        $dt->addDay();
    }

    return $dt->format('Y-m-d\TH:i');
}

function pdfLetter(): UploadedFile
{
    return UploadedFile::fake()->create('surat-permohonan.pdf', 120, 'application/pdf');
}

test('visitor creating leadership appointment auto-maps active sekpri pic, stays pending, sends single sekpri email, and syncs google calendar immediately', function () {
    $response = $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => nextWeekdaySchedule(),
        'purpose' => 'Koordinasi penyelarasan program dosen.',
        'letter' => pdfLetter(),
    ]);

    $response->assertRedirect(route('appointments.index'));

    $appointment = Appointment::sole();
    $correspondence = $appointment->leadershipCorrespondence;

    expect($appointment->status)->toBe('Pending')
        ->and($appointment->team_id)->toBe($this->teamSekpri->id)
        ->and($appointment->staff_id)->toBe($this->sekpriStaff->id)
        ->and($appointment->assigned_by)->toBe($this->visitorUser->id)
        ->and($appointment->assigned_at)->not->toBeNull()
        ->and($appointment->assignmentHistories()->count())->toBe(1)
        ->and($correspondence->director_email)->toBeNull()
        ->and($appointment->isCalendarEligible())->toBeTrue()
        ->and($appointment->isCalendarReady())->toBeTrue();

    // Exact 1 assignment email sent to assigned SEKPRI PIC (none to other SEKPRI, none to visitor/director)
    $sekpriEmails = Mail::sent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->sekpriUser->email));
    expect($sekpriEmails)->toHaveCount(1)
        ->and($sekpriEmails->first()->url)->toBe(route('leadership-correspondences.show', $correspondence))
        ->and($sekpriEmails->first()->message)->toContain('Korespondensi Pimpinan');

    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->otherSekpriUser->email));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->visitor->email));

    // Assigned SEKPRI receives DB notification pointing to leadership-correspondences.show
    $assignedNotif = DatabaseNotification::where('notifiable_id', $this->sekpriUser->id)
        ->where('type', 'meeting.assigned')
        ->sole();
    expect($assignedNotif->data['url'])->toBe(route('leadership-correspondences.show', $correspondence));

    // Google Calendar outbox created immediately on Pending with visitor + assigned SEKPRI PIC attendees
    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->sole();
    expect($outbox->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and(collect($outbox->payload['attendees'])->pluck('email')->all())->toEqualCanonicalizing([
            $this->visitor->email,
            $this->sekpriUser->email,
        ]);

    // Process outbox via Gateway mock -> creates event while still Pending
    $eventId = GoogleCalendarEventId::generate($appointment->id);
    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Not found'));
    $gateway->shouldReceive('createEvent')->with($eventId, Mockery::on(fn ($p) => collect($p['attendees'])->pluck('email')->all() === [
        $this->visitor->email,
        $this->sekpriUser->email,
    ]))->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $worker = new GoogleCalendarOutboxWorker($gateway);
    expect($worker->process($worker->claimNextEligible()))->toBeTrue();

    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole();
    expect($mapping->sync_status)->toBe(GoogleCalendarSyncStatus::Synced);
});

test('regular non-leadership appointment does not auto-map sekpri and preserves standard flow', function () {
    $generalTeam = Team::factory()->create(['code' => 'UMUM', 'name' => 'Tim Umum', 'is_active' => true]);
    $generalService = Service::factory()->create([
        'code' => 'LAYANAN-UMUM',
        'workflow_type' => ServiceWorkflowType::General,
        'is_active' => true,
    ]);
    $generalService->forceFill(['owner_team_id' => $generalTeam->id])->save();
    $generalService->teams()->attach($generalTeam->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    // Registered visitor cannot specify staff_id and standard service keeps staff_id = null until mapped
    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $generalService->id,
        'scheduled_at' => nextWeekdaySchedule(4, 14),
        'purpose' => 'Konsultasi umum.',
        'letter' => pdfLetter(),
    ])->assertRedirect(route('appointments.index'));

    $appointment = Appointment::where('service_id', $generalService->id)->sole();
    expect($appointment->staff_id)->toBeNull()
        ->and($appointment->team_id)->toBeNull();
});

test('leadership appointment creation fails cleanly when no active sekpri pic exists', function () {
    $this->sekpriStaff->update(['is_active' => false]);
    $this->otherSekpriStaff->update(['is_active' => false]);

    $response = $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => nextWeekdaySchedule(),
        'purpose' => 'Audiensi tanpa SEKPRI aktif.',
        'letter' => pdfLetter(),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect(Appointment::count())->toBe(0);
});

test('simplified operational lifecycle works end-to-end without six correspondence steps and enforces assigned sekpri pic only', function () {
    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => nextWeekdaySchedule(),
        'purpose' => 'Audiensi langsung operasional.',
        'letter' => pdfLetter(),
    ])->assertRedirect();

    $appointment = Appointment::sole();
    $correspondence = $appointment->leadershipCorrespondence;

    // Non-assigned SEKPRI is forbidden from verifying, rejecting, rescheduling, starting, completing, and director email update
    $this->actingAs($this->otherSekpriUser)->post(route('appointments.approve', $appointment))->assertForbidden();
    $this->actingAs($this->otherSekpriUser)->post(route('appointments.reject', $appointment), ['reason' => 'Coba tolak'])->assertForbidden();
    $this->actingAs($this->otherSekpriUser)->post(route('appointments.start', $appointment))->assertForbidden();
    $this->actingAs($this->otherSekpriUser)->patch(route('appointments.leadership-correspondence.director-email', [
        'appointment' => $appointment,
        'leadershipCorrespondence' => $correspondence,
    ]), ['director_email' => 'direktur@kemdiktisaintek.go.id'])->assertForbidden();

    // Non-assigned SEKPRI sees can_verify = false on detail page
    $this->actingAs($this->otherSekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointment_capabilities.can_verify', false)
            ->where('appointment_capabilities.can_start', false)
            ->where('layout_variant', 'secretary')
        );

    // Assigned SEKPRI sees can_verify = true on both leadership-correspondences.show & legacy appointments.show
    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointment_capabilities.can_verify', true)
            ->where('appointment_capabilities.can_start', false)
            ->where('layout_variant', 'secretary')
        );

    $this->actingAs($this->sekpriUser)
        ->get(route('appointments.show', $appointment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('transitions.can_approve', true)
            ->where('layout_variant', 'secretary')
        );

    Mail::fake();

    // Assigned SEKPRI verifies directly (Pending -> Approved) WITHOUT optional director_email and WITHOUT 6-step correspondence!
    $this->actingAs($this->sekpriUser)
        ->post(route('appointments.approve', $appointment), ['director_email' => null])
        ->assertRedirect();

    expect($appointment->fresh()->status)->toBe('Approved')
        ->and($correspondence->fresh()->director_email)->toBeNull();

    // Verifying did NOT duplicate calendar outbox and sent NO email to SEKPRI itself or director
    expect(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe(1);
    Mail::assertNothingSent();

    // Start meeting (Approved -> In Progress)
    $this->actingAs($this->sekpriUser)->post(route('appointments.start', $appointment))->assertRedirect();
    expect($appointment->fresh()->status)->toBe('In Progress');
    Mail::assertNothingSent();

    // Complete meeting (In Progress -> Completed) -> sends 1 feedback email to visitor, zero to director or sekpri
    $this->actingAs($this->sekpriUser)->post(route('appointments.complete', $appointment))->assertRedirect();

    $completed = $appointment->fresh();
    expect($completed->status)->toBe('Completed')
        ->and($completed->feedback_email_sent_at)->not->toBeNull();

    Mail::assertSent(NotificationMail::class, 1);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->visitor->email));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->sekpriUser->email));
});

test('optional director email updates same calendar event without sending email to director and can be cleared back to null', function () {
    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => nextWeekdaySchedule(),
        'purpose' => 'Pertemuan opsional direktur.',
        'letter' => pdfLetter(),
    ])->assertRedirect();

    $appointment = Appointment::sole();
    $correspondence = $appointment->leadershipCorrespondence;
    $eventId = GoogleCalendarEventId::generate($appointment->id);

    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Not found'));
    $gateway->shouldReceive('createEvent')->with($eventId, Mockery::on(fn ($p) => collect($p['attendees'])->pluck('email')->all() === [
        $this->visitor->email,
        $this->sekpriUser->email,
    ]))->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    $worker = new GoogleCalendarOutboxWorker($gateway);
    expect($worker->process($worker->claimNextEligible()))->toBeTrue();

    Mail::fake();

    // Assigned SEKPRI optionally saves director_email -> no app email to director, schedules Calendar patch
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.director-email', [
            'appointment' => $appointment,
            'leadershipCorrespondence' => $correspondence,
        ]), ['director_email' => 'direktur.daya@kemdiktisaintek.go.id'])
        ->assertRedirect();

    Mail::assertNothingSent();
    expect($correspondence->fresh()->director_email)->toBe('direktur.daya@kemdiktisaintek.go.id');

    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'etag' => '"v1"', 'status' => 'confirmed']));
    $gateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(fn ($p) => collect($p['attendees'])->pluck('email')->all() === [
            $this->visitor->email,
            $this->sekpriUser->email,
            'direktur.daya@kemdiktisaintek.go.id',
        ]), '"v1"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    expect($worker->process($worker->claimNextEligible()))->toBeTrue();

    // SEKPRI skips / clears director_email to null -> patches same event back cleanly keeping visitor + sekpri
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.director-email', [
            'appointment' => $appointment,
            'leadershipCorrespondence' => $correspondence,
        ]), ['director_email' => null])
        ->assertRedirect();

    expect($correspondence->fresh()->director_email)->toBeNull();
    Mail::assertNothingSent();

    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'etag' => '"v2"', 'status' => 'confirmed']));
    $gateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(fn ($p) => collect($p['attendees'])->pluck('email')->all() === [
            $this->visitor->email,
            $this->sekpriUser->email,
        ]), '"v2"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));

    expect($worker->process($worker->claimNextEligible()))->toBeTrue();
    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('rejecting and rescheduling assigned pending leadership appointment cancel or update google calendar event properly', function () {
    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => nextWeekdaySchedule(3, 10),
        'purpose' => 'Uji reschedule & reject.',
        'letter' => pdfLetter(),
    ])->assertRedirect();

    $appointment = Appointment::sole();
    $oldStart = $appointment->scheduled_at->toIso8601String();

    $this->actingAs($this->sekpriUser)
        ->post(route('appointments.reschedule', $appointment), [
            'scheduled_at' => nextWeekdaySchedule(6, 14),
            'remarks' => 'Penyesuaian jadwal pimpinan.',
        ])
        ->assertRedirect();

    $latestUpsert = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->latest('id')
        ->first();
    expect($latestUpsert->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($latestUpsert->payload['scheduled_at'])->not->toBe($oldStart);

    // Reconciliation considers assigned Pending Leadership Appointment active
    $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole();
    $eventId = $mapping->google_event_id;
    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Deleted manually'));

    $this->app->instance(GoogleCalendarGateway::class, $gateway);
    $report = app(GoogleCalendarReconciliationService::class)->reconcile();
    expect($report->driftCount)->toBe(1)
        ->and($report->outboxScheduledCount)->toBe(1);

    // Rejecting appointment queues calendar cancel
    $this->actingAs($this->sekpriUser)
        ->post(route('appointments.reject', $appointment), ['reason' => 'Jadwal tidak memungkinkan'])
        ->assertRedirect();

    expect($appointment->fresh()->status)->toBe('Rejected');
    $cancelOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Cancel)
        ->sole();
    expect($cancelOutbox->status)->toBe(GoogleCalendarOutboxStatus::Pending);
});

test('secretary dashboard action required tracks operational appointment status cleanly', function () {
    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => nextWeekdaySchedule(),
        'purpose' => 'Uji sinkronisasi dashboard.',
        'letter' => pdfLetter(),
    ])->assertRedirect();

    $appointment = Appointment::sole();

    $this->actingAs($this->sekpriUser)
        ->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('actionRequired.0.appointment.status', 'Pending')
        );

    $this->actingAs($this->sekpriUser)->post(route('appointments.approve', $appointment))->assertRedirect();
    $this->actingAs($this->sekpriUser)->post(route('appointments.start', $appointment))->assertRedirect();
    $this->actingAs($this->sekpriUser)->post(route('appointments.complete', $appointment))->assertRedirect();

    // After operational completion, actionRequired removes it even though 6-step correspondence wasn't run
    $this->actingAs($this->sekpriUser)
        ->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('actionRequired', 0)
            ->where('meetingMetrics.realized', 1)
        );
});

test('walk-in workflow remains independent with sekpri pic verification and zero operational visitor email', function () {
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'visit_source' => VisitSource::WALK_IN->value,
        'visit_status' => VisitStatus::CREATED->value,
        'team_id' => $this->teamSekpri->id,
        'staff_id' => $this->sekpriStaff->id,
        'assigned_by' => $this->sekpriUser->id,
        'assigned_at' => now(),
    ]);

    $letterPath = "letters/{$visit->id}.pdf";
    Storage::disk('assignment-letters')->put($letterPath, 'pdf content');
    $visit->assignmentLetter()->create([
        'file_path' => $letterPath,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    Mail::fake();
    $this->actingAs($this->sekpriUser)->post(route('visits.verify', $visit))->assertRedirect();
    expect($visit->fresh()->visit_status)->toBe(VisitStatus::VERIFIED->value);
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->visitor->email));
});
