<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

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
        'name' => 'Sekpri PIC Satu',
        'email' => 'sekpri.satu@ditdaya.kemdiktisaintek.go.id',
    ]);
    $this->sekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $this->sekpriStaff = Staff::factory()->create([
        'user_id' => $this->sekpriUser->id,
        'position_id' => $this->sekpriPosition->id,
        'name' => 'Sekpri PIC Satu',
        'email' => 'sekpri.satu@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $this->sekpriStaff);

    $this->otherSekpriUser = User::factory()->create([
        'name' => 'Sekpri PIC Dua',
        'email' => 'sekpri.dua@ditdaya.kemdiktisaintek.go.id',
    ]);
    $this->otherSekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $this->otherSekpriStaff = Staff::factory()->create([
        'user_id' => $this->otherSekpriUser->id,
        'position_id' => $this->sekpriPosition->id,
        'name' => 'Sekpri PIC Dua',
        'email' => 'sekpri.dua@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $this->otherSekpriStaff);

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
        'name' => 'Dr. Siti Pemohon',
        'email' => 'siti.pemohon@example.com',
    ]);
});

afterEach(function () {
    $this->travelBack();
});

function createCreatedWalkInLeadershipVisit(object $test): Visit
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

test('admin can verify walk-in leadership correspondence visit after official PIC assignment', function () {
    Mail::fake();

    $visit = createCreatedWalkInLeadershipVisit($this);
    app(MeetingAssignmentService::class)->assign($visit, $this->sekpriTeam, $this->sekpriStaff, $this->admin);
    Mail::fake();

    $this->actingAs($this->admin)
        ->get(route('visits.show', $visit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.reception', true)
            ->where('transitions.can_verify', true)
        );

    $this->actingAs($this->admin)
        ->post(route('visits.verify', $visit), ['remarks' => 'Diverifikasi admin'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('Verified')
        ->and($visit->leadershipCorrespondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted);

    Mail::assertNothingSent();
});

test('front office can verify walk-in leadership correspondence visit after official PIC assignment', function () {
    Mail::fake();

    $visit = createCreatedWalkInLeadershipVisit($this);
    app(MeetingAssignmentService::class)->assign($visit, $this->sekpriTeam, $this->sekpriStaff, $this->frontOffice);
    Mail::fake();

    $this->actingAs($this->frontOffice)
        ->get(route('visits.show', $visit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.reception', true)
            ->where('transitions.can_verify', true)
        );

    $this->actingAs($this->frontOffice)
        ->post(route('visits.verify', $visit), ['remarks' => 'Diverifikasi FO'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('Verified')
        ->and($visit->leadershipCorrespondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted);

    Mail::assertNothingSent();
});

test('assigned SEKPRI can view verify action, verify walk-in visit, preserve administrative independence, send no visitor email, and continue operational workflow', function () {
    Mail::fake();

    $visit = createCreatedWalkInLeadershipVisit($this);
    $correspondence = $visit->leadershipCorrespondence()->firstOrFail();

    // Official assignment via endpoint
    $this->actingAs($this->frontOffice)
        ->put(route('visits.assignment.update', $visit), [
            'team_id' => $this->sekpriTeam->id,
            'staff_id' => $this->sekpriStaff->id,
        ])->assertRedirect();

    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->visitor->email));

    // Reset Mail fake before SEKPRI operational verification
    Mail::fake();

    // Assigned SEKPRI sees the visit in secretary dashboard actionRequired and verify capability in both views
    $this->actingAs($this->sekpriUser)
        ->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('actionRequired', 1)
            ->where('actionRequired.0.id', $correspondence->id)
        );

    $this->actingAs($this->sekpriUser)
        ->get(route('visits.show', $visit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.reception', true)
            ->where('transitions.can_verify', true)
            ->where('transitions.can_start_service', false)
        );

    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('is_walk_in_visit', true)
            ->where('can.verify', false)
            ->where('visit_capabilities.can_verify', true)
            ->where('visit_capabilities.can_start_service', false)
            ->where('visit_capabilities.can_complete', false)
        );

    // Assigned SEKPRI verifies Walk-in Visit
    $this->actingAs($this->sekpriUser)
        ->post(route('visits.verify', $visit), ['remarks' => 'Berkas lengkap oleh SEKPRI PIC'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('Verified')
        ->and($visit->ticket_number)->toBe('WS-01')
        ->and($visit->logs()->where('new_status', 'Verified')->count())->toBe(1)
        ->and($visit->logs()->where('new_status', 'Verified')->value('actor_id'))->toBe($this->sekpriUser->id)
        ->and($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted)
        ->and($correspondence->logs()->count())->toBe(1);

    // Administrative correspondence endpoints remain blocked (403)
    foreach (['verify', 'approve', 'forward', 'complete', 'director-email'] as $actionRoute) {
        $this->actingAs($this->sekpriUser)
            ->patch(route("visits.leadership-correspondence.{$actionRoute}", [$visit, $correspondence]))
            ->assertForbidden();
    }

    // Zero emails sent by SEKPRI operational verification
    Mail::assertNothingSent();

    // UI capabilities immediately transition from Verify to Start Service
    $this->actingAs($this->sekpriUser)
        ->get(route('visits.show', $visit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('visit.visit_status', 'Verified')
            ->where('transitions.can_verify', false)
            ->where('transitions.can_start_service', true)
        );

    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('correspondence.visit.visit_status', 'Verified')
            ->where('visit_capabilities.can_verify', false)
            ->where('visit_capabilities.can_start_service', true)
            ->where('visit_capabilities.can_complete', false)
        );

    // Assigned SEKPRI can immediately proceed with operational start-service & complete
    $this->actingAs($this->sekpriUser)->post(route('visits.start-service', $visit))->assertRedirect()->assertSessionHas('success');
    $this->actingAs($this->sekpriUser)->post(route('visits.complete', $visit))->assertRedirect()->assertSessionHas('success');

    expect($visit->fresh()->visit_status)->toBe('Completed')
        ->and($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted);

    Mail::assertNothingSent();
});

test('unassigned visit cannot be verified by SEKPRI and shows no verify button', function () {
    $visit = createCreatedWalkInLeadershipVisit($this);
    $correspondence = $visit->leadershipCorrespondence()->firstOrFail();

    $this->actingAs($this->sekpriUser)
        ->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('actionRequired', 0));

    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('visit_capabilities.can_verify', false)
        );

    $this->actingAs($this->sekpriUser)
        ->get(route('visits.show', $visit))
        ->assertForbidden();

    $this->actingAs($this->sekpriUser)
        ->post(route('visits.verify', $visit))
        ->assertForbidden();

    expect($visit->fresh()->visit_status)->toBe('Created');
});

test('SEKPRI cannot verify visit assigned to another SEKPRI PIC', function () {
    $visit = createCreatedWalkInLeadershipVisit($this);
    app(MeetingAssignmentService::class)->assign($visit, $this->sekpriTeam, $this->sekpriStaff, $this->admin);
    $correspondence = $visit->leadershipCorrespondence()->firstOrFail();

    $this->actingAs($this->otherSekpriUser)
        ->get(route('secretary.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('actionRequired', 0));

    $this->actingAs($this->otherSekpriUser)
        ->get(route('leadership-correspondences.show', $correspondence))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('visit_capabilities.can_verify', false)
        );

    $this->actingAs($this->otherSekpriUser)
        ->get(route('visits.show', $visit))
        ->assertForbidden();

    $this->actingAs($this->otherSekpriUser)
        ->post(route('visits.verify', $visit))
        ->assertForbidden();

    expect($visit->fresh()->visit_status)->toBe('Created');
});

test('users without permission or unassigned staff and visitors are forbidden from verifying walk-in leadership visit', function () {
    $visit = createCreatedWalkInLeadershipVisit($this);
    app(MeetingAssignmentService::class)->assign($visit, $this->sekpriTeam, $this->sekpriStaff, $this->admin);

    $regularStaffUser = User::factory()->create()->assignRole(RoleName::STAFF->value);
    Staff::factory()->create(['user_id' => $regularStaffUser->id, 'is_active' => true]);

    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $plainUser = User::factory()->create();

    foreach ([$regularStaffUser, $visitorUser, $plainUser] as $actor) {
        $this->actingAs($actor)
            ->post(route('visits.verify', $visit))
            ->assertForbidden();
    }

    // Revoking verify permission from LEADERSHIP_SECRETARY blocks verification even for assigned PIC
    $role = Role::findByName(RoleName::LEADERSHIP_SECRETARY->value);
    $role->revokePermissionTo(PermissionName::LeadershipCorrespondenceVerify->value);
    $this->sekpriUser->unsetRelation('roles');

    $this->actingAs($this->sekpriUser)
        ->post(route('visits.verify', $visit))
        ->assertForbidden();

    $role->givePermissionTo(PermissionName::LeadershipCorrespondenceVerify->value);
    expect($visit->fresh()->visit_status)->toBe('Created');
});

test('SEKPRI cannot verify visit when assignment metadata is incomplete or appointment-sourced', function () {
    // Incomplete assignment (missing assigned_by / assigned_at)
    $incompleteVisit = createCreatedWalkInLeadershipVisit($this);
    $incompleteVisit->update([
        'team_id' => $this->sekpriTeam->id,
        'staff_id' => $this->sekpriStaff->id,
        'assigned_by' => null,
        'assigned_at' => null,
    ]);

    $this->actingAs($this->sekpriUser)
        ->post(route('visits.verify', $incompleteVisit))
        ->assertForbidden();

    // Appointment-sourced visit cannot use SEKPRI walk-in verification
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpriTeam->id,
        'staff_id' => $this->sekpriStaff->id,
        'assigned_by' => $this->admin->id,
        'assigned_at' => now(),
        'status' => 'Approved',
    ]);
    $appointmentVisit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'appointment_id' => $appointment->id,
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpriTeam->id,
        'staff_id' => $this->sekpriStaff->id,
        'assigned_by' => $this->admin->id,
        'assigned_at' => now(),
        'visit_source' => 'Appointment',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($this->sekpriUser)
        ->post(route('visits.verify', $appointmentVisit))
        ->assertForbidden();
});

test('appointment leadership correspondence workflow remains completely unaffected', function () {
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

    $this->actingAs($this->sekpriUser)->post(route('appointments.start', $appointment))->assertRedirect();
    $this->actingAs($this->sekpriUser)->post(route('appointments.complete', $appointment))->assertRedirect();

    expect($appointment->fresh()->status)->toBe('Completed')
        ->and($appointment->fresh()->feedback_email_sent_at)->not->toBeNull();

    Mail::assertSentCount(7);
});
