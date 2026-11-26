<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\LeadershipCorrespondenceService;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    Storage::fake('assignment-letters');

    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->sekpriPosition = Position::firstOrCreate(
        ['name' => 'Sekretaris Pimpinan'],
        ['description' => 'Sekretaris Pimpinan', 'is_active' => true]
    );

    $this->sekpriTeam = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        ['name' => 'Sekretariat Pimpinan', 'is_active' => true]
    );

    $this->sekpriUser = User::factory()->create([
        'name' => 'Anis Sekpri',
        'email' => 'anis.sekpri@ditdaya.kemdiktisaintek.go.id',
    ]);
    $this->sekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $this->sekpriStaff = Staff::factory()->create([
        'user_id' => $this->sekpriUser->id,
        'position_id' => $this->sekpriPosition->id,
        'name' => 'Anis Sekpri',
        'email' => 'anis.sekpri@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $this->sekpriStaff);

    $this->leadershipService = Service::where('code', 'KORESPONDENSI-PIMPINAN')->first();
    if ($this->leadershipService === null) {
        $this->leadershipService = Service::factory()->create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'queue_prefix' => 'S',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]);
    } else {
        $this->leadershipService->forceFill([
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'queue_prefix' => $this->leadershipService->queue_prefix ?: 'S',
            'is_active' => true,
        ])->save();
    }
    $this->leadershipService->forceFill(['owner_team_id' => $this->sekpriTeam->id])->save();
    $this->sekpriTeam->services()->syncWithoutDetaching([
        $this->leadershipService->id => ['id' => (string) Str::uuid(), 'is_active' => true],
    ]);

    TeamAttendance::factory()->create([
        'team_id' => $this->sekpriTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
        'recorded_by' => $this->admin->id,
    ]);
    app(LeadershipServiceAvailabilityService::class)->open($this->admin, now('Asia/Jakarta')->toDateString());

    $this->visitor = Visitor::factory()->create([
        'name' => 'Dr. Hendra Tamu',
        'email' => 'hendra.tamu@example.com',
    ]);
});

afterEach(function () {
    $this->travelBack();
});

function createWalkInLeadershipVisit(object $test): Visit
{
    $visit = Visit::factory()->create([
        'visitor_id' => $test->visitor->id,
        'service_id' => $test->leadershipService->id,
        'staff_id' => null,
        'team_id' => null,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'arrived_at' => now('Asia/Jakarta')->utc(),
        'ticket_lifecycle_version' => 1,
    ]);

    $file = UploadedFile::fake()->create('surat-tugas.pdf', 128, 'application/pdf');
    $path = $file->store('visit-letters', 'assignment-letters');
    $visit->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 128 * 1024,
    ]);

    return $visit;
}

test('walk-in leadership correspondence follows unified VisitWorkflowService end-to-end without visitor email', function () {
    Mail::fake();
    Excel::fake();

    $visit = createWalkInLeadershipVisit($this);
    $correspondence = LeadershipCorrespondence::where('visit_id', $visit->id)->firstOrFail();

    // Created state: SEKPRI sees read-only status, no correspondence admin capabilities, and NO operational buttons
    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('is_walk_in_visit', true)
            ->where('can.verify', false)
            ->where('can.approve', false)
            ->where('can.reject', false)
            ->where('can.requestRevision', false)
            ->where('can.forwardToLeadership', false)
            ->where('can.recordResponse', false)
            ->where('can.complete', false)
            ->where('visit_capabilities.can_verify', false)
            ->where('visit_capabilities.can_start_service', false)
            ->where('visit_capabilities.can_complete', false)
            ->where('visit_capabilities.can_record_result', false)
        );

    // Correspondence administrative endpoints MUST reject Walk-in visits without sending email
    foreach (['verify', 'approve', 'forward', 'complete', 'director-email'] as $actionRoute) {
        $this->actingAs($this->sekpriUser)
            ->patch(route("visits.leadership-correspondence.{$actionRoute}", [$visit, $correspondence]))
            ->assertForbidden();
    }
    $this->actingAs($this->sekpriUser)
        ->patch(route('visits.leadership-correspondence.reject', [$visit, $correspondence]), ['reason' => 'Ditolak'])
        ->assertForbidden();
    $this->actingAs($this->sekpriUser)
        ->patch(route('visits.leadership-correspondence.request-revision', [$visit, $correspondence]), ['reason' => 'Revisi'])
        ->assertForbidden();
    $this->actingAs($this->sekpriUser)
        ->patch(route('visits.leadership-correspondence.response', [$visit, $correspondence]), ['public_response' => 'Ok'])
        ->assertForbidden();

    expect(fn () => app(LeadershipCorrespondenceService::class)->verify($correspondence, $this->sekpriUser))
        ->toThrow(AuthorizationException::class);

    // Unassigned SEKPRI cannot verify data before PIC assignment
    $this->actingAs($this->sekpriUser)
        ->post(route('visits.verify', $visit))
        ->assertForbidden();

    // Admin/FO assigns PIC SEKPRI and verifies data -> Verified
    $this->actingAs($this->frontOffice)
        ->put(route('visits.assignment.update', $visit), [
            'team_id' => $this->sekpriTeam->id,
            'staff_id' => $this->sekpriStaff->id,
        ])->assertRedirect();

    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->visitor->email));

    // Reset Mail fake so we prove ZERO emails are triggered by operational transitions
    Mail::fake();

    $this->actingAs($this->frontOffice)
        ->post(route('visits.verify', $visit))
        ->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('Verified')
        ->and($visit->ticket_number)->toBe('WS-01');

    // SEKPRI now sees "Mulai Melayani" (can_start_service = true) and Walk-in appears in secretary dashboard actionRequired
    $this->actingAs($this->sekpriUser)
        ->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('actionRequired', 1)
            ->where('actionRequired.0.id', $correspondence->id)
        );

    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('correspondence.visit.visit_status', 'Verified')
            ->where('visit_capabilities.can_verify', false)
            ->where('visit_capabilities.can_start_service', true)
            ->where('visit_capabilities.can_complete', false)
            ->where('visit_capabilities.can_record_result', false)
            ->where('visit_assignment.staff.id', $this->sekpriStaff->id)
        );

    // SEKPRI clicks Mulai Melayani -> In Service + started_at
    $this->actingAs($this->sekpriUser)
        ->post(route('visits.start-service', $visit), ['remarks' => 'Dimulai oleh sekretaris'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('In Service')
        ->and($visit->started_at)->not->toBeNull()
        ->and($visit->completed_at)->toBeNull();

    // SEKPRI now sees "Selesaikan Pelayanan" (can_complete = true)
    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('correspondence.visit.visit_status', 'In Service')
            ->where('visit_capabilities.can_start_service', false)
            ->where('visit_capabilities.can_complete', true)
            ->where('visit_capabilities.can_record_result', false)
        );

    // SEKPRI clicks Selesaikan Pelayanan -> Completed + completed_at
    $this->actingAs($this->sekpriUser)
        ->post(route('visits.complete', $visit), ['remarks' => 'Pelayanan selesai'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('Completed')
        ->and($visit->completed_at)->not->toBeNull()
        ->and($visit->logs()->pluck('new_status')->all())->toBe(['Verified', 'In Service', 'Completed'])
        ->and($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted)
        ->and(Visit::count())->toBe(1)
        ->and(LeadershipCorrespondence::count())->toBe(1);

    // CRITICAL: No email sent to visitor for ANY Walk-in operational transition
    Mail::assertNothingSent();

    // SEKPRI can record service result on the same Visit record without email
    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('correspondence.visit.visit_status', 'Completed')
            ->where('visit_capabilities.can_start_service', false)
            ->where('visit_capabilities.can_complete', false)
            ->where('visit_capabilities.can_record_result', true)
        );

    $this->actingAs($this->sekpriUser)
        ->put(route('visits.service-result.update', $visit), [
            'meeting_result' => 'Berkas diterima pimpinan untuk disposisi.',
            'follow_up' => 'Kirim salinan surat balasan.',
            'follow_up_status' => 'Selesai',
        ])->assertRedirect();

    expect($visit->fresh()->meeting_result)->toBe('Berkas diterima pimpinan untuk disposisi.')
        ->and($visit->fresh()->result_recorded_by)->toBe($this->sekpriUser->id);

    Mail::assertNothingSent();

    // Admin & FO immediately see Completed status, no Mulai Melayani button, QR feedback active
    foreach ([$this->admin, $this->frontOffice] as $actor) {
        $this->actingAs($actor)->get(route('history.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('history.data.0.id', $visit->id)
                ->where('history.data.0.status', 'Completed')
            );

        $this->actingAs($actor)->get(route('visits.show', $visit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('visit.visit_status', 'Completed')
                ->where('transitions.can_verify', false)
                ->where('transitions.can_start_service', false)
                ->where('transitions.can_complete', false)
                ->where('feedbackQr', fn ($qr) => $qr !== null && isset($qr['url'], $qr['svg']))
            );

        $this->actingAs($actor)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.completed', 1)
                ->where('summary.in_service', 0)
            );
    }

    // Monitoring layanan counts visit as finished
    $this->actingAs($this->admin)->get(route('service-monitoring.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.finished', 1)
            ->where('summary.waiting_service', 0)
        );

    // Secretary statistics reflects realized visit & completed Walk-in leaves actionRequired
    $this->actingAs($this->sekpriUser)->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('actionRequired', 0)
        );

    $this->actingAs($this->sekpriUser)->get(route('secretary.statistics'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetingMetrics.realized', 1)
        );

    // Exports work without error
    $this->actingAs($this->admin)->get(route('history.export'))->assertOk();
    $this->actingAs($this->sekpriUser)->get(route('leadership-correspondences.export'))->assertOk();
    Excel::assertDownloaded('Leadership_Correspondence.xlsx');
});

test('authorization blocks unassigned SEKPRI, general visits for SEKPRI, and non-SEKPRI staff', function () {
    $visit = createWalkInLeadershipVisit($this);
    $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'team_id' => $this->sekpriTeam->id,
        'staff_id' => $this->sekpriStaff->id,
    ])->assertRedirect();
    $this->actingAs($this->frontOffice)->post(route('visits.verify', $visit))->assertSessionHas('success');

    // Second SEKPRI user who is NOT assigned as PIC
    $otherSekpriUser = User::factory()->create();
    $otherSekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $otherSekpriStaff = Staff::factory()->create([
        'user_id' => $otherSekpriUser->id,
        'position_id' => $this->sekpriPosition->id,
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $otherSekpriStaff);

    $this->actingAs($otherSekpriUser)->get(route('visits.show', $visit))->assertForbidden();
    $this->actingAs($otherSekpriUser)->post(route('visits.start-service', $visit))->assertForbidden();

    // Non-SEKPRI regular Staff cannot touch leadership visit
    $regularTeam = Team::factory()->create(['code' => 'KARIR', 'is_active' => true]);
    TeamAttendance::factory()->create([
        'team_id' => $regularTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
        'recorded_by' => $this->admin->id,
    ]);
    $generalService = Service::factory()->create(['workflow_type' => ServiceWorkflowType::General, 'is_active' => true]);
    $regularTeam->services()->attach($generalService->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $regularStaffUser = User::factory()->create();
    $regularStaffUser->assignRole(RoleName::STAFF->value);
    $regularStaff = Staff::factory()->create(['user_id' => $regularStaffUser->id, 'is_active' => true]);
    app(TeamManagementService::class)->addMember($regularTeam, $regularStaff);

    $this->actingAs($regularStaffUser)->get(route('visits.show', $visit))->assertForbidden();
    $this->actingAs($regularStaffUser)->post(route('visits.start-service', $visit))->assertForbidden();

    // Assigned SEKPRI cannot access or process a General Workflow visit
    $generalVisit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $generalService->id,
        'team_id' => $regularTeam->id,
        'staff_id' => $regularStaff->id,
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Verified',
    ]);
    $this->actingAs($this->sekpriUser)->get(route('visits.show', $generalVisit))->assertForbidden();
    $this->actingAs($this->sekpriUser)->post(route('visits.start-service', $generalVisit))->assertForbidden();

    // Regular Staff still runs General Walk-in Workflow normally
    $this->actingAs($regularStaffUser)->post(route('visits.start-service', $generalVisit))->assertSessionHas('success');
    $this->actingAs($regularStaffUser)->post(route('visits.complete', $generalVisit))->assertSessionHas('success');
    expect($generalVisit->fresh()->visit_status)->toBe('Completed');
});

test('appointment correspondence workflow keeps administrative transitions, correspondence mail, and completion feedback email', function () {
    Mail::fake();

    $appointment = Appointment::factory()->create([
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpriTeam->id,
        'staff_id' => $this->sekpriStaff->id,
        'visitor_id' => $this->visitor->id,
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addHour(),
    ]);

    $correspondence = $appointment->leadershipCorrespondence()->firstOrFail();

    // Administrative workflow continues to function for Appointment
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.verify', [$appointment, $correspondence]))
        ->assertRedirect();
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.verify', [$appointment, $correspondence]))
        ->assertRedirect();
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.approve', [$appointment, $correspondence]))
        ->assertRedirect();
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.forward', [$appointment, $correspondence]))
        ->assertRedirect();
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.response', [$appointment, $correspondence]), [
            'public_response' => 'Diterima',
        ])->assertRedirect();
    $this->actingAs($this->sekpriUser)
        ->patch(route('appointments.leadership-correspondence.complete', [$appointment, $correspondence]))
        ->assertRedirect();

    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Completed);

    // Appointment meeting start & completion keep working with feedback email
    $this->actingAs($this->sekpriUser)->post(route('appointments.start', $appointment))->assertRedirect();
    $this->actingAs($this->sekpriUser)->post(route('appointments.complete', $appointment))->assertRedirect();

    expect($appointment->fresh()->status)->toBe('Completed')
        ->and($appointment->fresh()->feedback_email_sent_at)->not->toBeNull();

    Mail::assertSentCount(7);
});

test('reconciliation command detects and idempotently reconciles only stale completed walk-in correspondences without touching appointments', function () {
    $visit = createWalkInLeadershipVisit($this);
    $visit->update(['visit_status' => 'Verified']);
    $correspondence = $visit->leadershipCorrespondence;
    $decidedAt = now()->subHours(2)->startOfSecond();
    $correspondence->update([
        'status' => LeadershipCorrespondenceStatus::Completed,
        'decided_at' => $decidedAt,
    ]);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->leadershipService->id,
        'visitor_id' => $this->visitor->id,
        'status' => 'Approved',
    ]);
    $appointment->leadershipCorrespondence->update([
        'status' => LeadershipCorrespondenceStatus::Completed,
        'decided_at' => $decidedAt,
    ]);

    // Dry-run does not mutate DB
    $this->artisan('visits:reconcile-leadership-completed')->assertSuccessful();
    expect($visit->fresh()->visit_status)->toBe('Verified');

    // Apply reconciles Walk-in Visit using historical decided_at and writes VisitLog
    $this->artisan('visits:reconcile-leadership-completed --apply')->assertSuccessful();
    $visit->refresh();
    expect($visit->visit_status)->toBe('Completed')
        ->and($visit->completed_at->equalTo($decidedAt))->toBeTrue()
        ->and($visit->logs()->where('new_status', 'Completed')->count())->toBe(1)
        ->and($appointment->fresh()->status)->toBe('Approved');

    // Re-running is idempotent and creates no duplicate log
    $this->artisan('visits:reconcile-leadership-completed --apply')->assertSuccessful();
    expect($visit->logs()->where('new_status', 'Completed')->count())->toBe(1);
});
