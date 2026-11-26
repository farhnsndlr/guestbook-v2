<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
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
use App\Services\NotificationService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    Storage::fake('assignment-letters');
    Mail::fake();

    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $this->frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);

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
        'email' => 'sekpri.notif1@ditdaya.kemdiktisaintek.go.id',
    ]);
    $this->sekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $this->sekpriStaff = Staff::factory()->create([
        'user_id' => $this->sekpriUser->id,
        'position_id' => $this->sekpriPosition->id,
        'name' => 'Sekpri PIC Satu',
        'email' => 'sekpri.notif1@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $this->sekpriStaff);

    $this->otherSekpriUser = User::factory()->create([
        'name' => 'Sekpri PIC Dua',
        'email' => 'sekpri.notif2@ditdaya.kemdiktisaintek.go.id',
    ]);
    $this->otherSekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $this->otherSekpriStaff = Staff::factory()->create([
        'user_id' => $this->otherSekpriUser->id,
        'position_id' => $this->sekpriPosition->id,
        'name' => 'Sekpri PIC Dua',
        'email' => 'sekpri.notif2@ditdaya.kemdiktisaintek.go.id',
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

    $this->generalTeam = Team::factory()->create(['code' => 'UMUM', 'name' => 'Tim Layanan Umum', 'is_active' => true]);
    $this->generalService = Service::factory()->create([
        'code' => 'LAYANAN-UMUM',
        'name' => 'Layanan Umum',
        'queue_prefix' => 'U',
        'workflow_type' => ServiceWorkflowType::General,
        'owner_team_id' => $this->generalTeam->id,
        'is_active' => true,
    ]);
    $this->generalTeam->services()->syncWithoutDetaching([
        $this->generalService->id => ['id' => (string) Str::uuid(), 'is_active' => true],
    ]);
    TeamAttendance::factory()->create([
        'team_id' => $this->generalTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
        'recorded_by' => $this->admin->id,
    ]);

    $this->regularStaffUser = User::factory()->create(['email' => 'staff.notif@ditdaya.kemdiktisaintek.go.id'])
        ->assignRole(RoleName::STAFF->value);
    $this->regularStaff = Staff::factory()->create([
        'user_id' => $this->regularStaffUser->id,
        'name' => 'Pegawai Reguler',
        'email' => 'staff.notif@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->generalTeam, $this->regularStaff);

    $this->visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'name' => 'Dr. Pemohon Notifikasi',
        'email' => $this->visitorUser->email,
    ]);
});

afterEach(function () {
    $this->travelBack();
});

function makeWalkInLeadershipVisit(object $test): Visit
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

    $path = UploadedFile::fake()->create('surat.pdf', 64, 'application/pdf')->store('visit-letters', 'assignment-letters');
    $visit->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat.pdf',
        'file_size' => 64 * 1024,
    ]);

    return $visit;
}

test('assigning SEKPRI to walk-in leadership correspondence sends notification pointing to secretary correspondence page and stays in secretary portal', function () {
    $visit = makeWalkInLeadershipVisit($this);
    $correspondence = $visit->leadershipCorrespondence()->firstOrFail();

    $this->actingAs($this->frontOffice)
        ->put(route('visits.assignment.update', $visit), [
            'team_id' => $this->sekpriTeam->id,
            'staff_id' => $this->sekpriStaff->id,
        ])->assertRedirect();

    $notification = DatabaseNotification::query()
        ->where('notifiable_id', $this->sekpriUser->id)
        ->where('type', NotificationService::TYPE_MEETING_ASSIGNED)
        ->sole();

    $expectedUrl = route('leadership-correspondences.show', $correspondence);
    expect($notification->data['url'])->toBe($expectedUrl);

    // Clicking the notification marks it read and redirects into Secretary Portal
    $redirectResponse = $this->actingAs($this->sekpriUser)
        ->post(route('notifications.read', $notification));

    $redirectResponse->assertRedirect($expectedUrl);

    $this->actingAs($this->sekpriUser)
        ->get($expectedUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leadership-correspondences/show')
            ->where('layout_variant', 'secretary')
            ->where('visit_capabilities.can_verify', true)
            ->where('visit_assignment.staff.id', $this->sekpriStaff->id)
        );
});

test('assigning SEKPRI to appointment leadership correspondence sends notification pointing to secretary correspondence page and stays in secretary portal', function () {
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->leadershipService->id,
        'team_id' => null,
        'staff_id' => null,
        'status' => 'Pending',
        'scheduled_at' => now('Asia/Jakarta')->addDays(2),
    ]);
    $correspondence = $appointment->leadershipCorrespondence()->firstOrFail();

    $this->actingAs($this->admin)
        ->put(route('appointments.assignment.update', $appointment), [
            'team_id' => $this->sekpriTeam->id,
            'staff_id' => $this->sekpriStaff->id,
        ])->assertRedirect();

    $notification = DatabaseNotification::query()
        ->where('notifiable_id', $this->sekpriUser->id)
        ->where('type', NotificationService::TYPE_MEETING_ASSIGNED)
        ->sole();

    $expectedUrl = route('leadership-correspondences.show', $correspondence);
    expect($notification->data['url'])->toBe($expectedUrl);

    $this->actingAs($this->sekpriUser)
        ->post(route('notifications.read', $notification))
        ->assertRedirect($expectedUrl);

    $this->actingAs($this->sekpriUser)
        ->get($expectedUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leadership-correspondences/show')
            ->where('layout_variant', 'secretary')
            ->where('correspondence.id', $correspondence->id)
        );
});

test('assigning regular staff to visit or appointment preserves visits.show and appointments.show notification URLs', function () {
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->generalService->id,
        'team_id' => null,
        'staff_id' => null,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'ticket_lifecycle_version' => 1,
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $this->generalTeam, $this->regularStaff, $this->admin);

    $visitNotification = DatabaseNotification::query()
        ->where('notifiable_id', $this->regularStaffUser->id)
        ->where('type', NotificationService::TYPE_MEETING_ASSIGNED)
        ->latest('id')
        ->firstOrFail();

    expect($visitNotification->data['url'])->toBe(route('visits.show', $visit));

    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->generalService->id,
        'team_id' => null,
        'staff_id' => null,
        'status' => 'Pending',
        'scheduled_at' => now('Asia/Jakarta')->addDays(2),
    ]);

    app(MeetingAssignmentService::class)->assign($appointment, $this->generalTeam, $this->regularStaff, $this->admin);

    $apptNotification = DatabaseNotification::query()
        ->where('notifiable_id', $this->regularStaffUser->id)
        ->where('type', NotificationService::TYPE_MEETING_ASSIGNED)
        ->where('data->url', route('appointments.show', $appointment))
        ->first();

    expect($apptNotification)->not->toBeNull();
});

test('notification URL keeps old behavior when recipient holds administrator or front office role or correspondence is missing', function () {
    // 1. Admin/FO linked staff keeps standard visit/appointment route even when service has correspondence
    $foUser = User::factory()->create(['email' => 'fo.pic@ditdaya.kemdiktisaintek.go.id'])
        ->assignRole([RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value]);
    $foStaff = Staff::factory()->create([
        'user_id' => $foUser->id,
        'position_id' => $this->sekpriPosition->id,
        'email' => 'fo.pic@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $foStaff);

    $visitWithFoRecipient = makeWalkInLeadershipVisit($this);
    app(MeetingAssignmentService::class)->assign($visitWithFoRecipient, $this->sekpriTeam, $foStaff, $this->admin);

    $foNotification = DatabaseNotification::query()
        ->where('notifiable_id', $foUser->id)
        ->where('type', NotificationService::TYPE_MEETING_ASSIGNED)
        ->sole();

    expect($foNotification->data['url'])->toBe(route('visits.show', $visitWithFoRecipient));

    // 2. Fallback to visits.show when leadershipCorrespondence relation does not exist
    $visitWithoutCorrespondence = makeWalkInLeadershipVisit($this);
    $visitWithoutCorrespondence->leadershipCorrespondence()->delete();
    $visitWithoutCorrespondence->unsetRelation('leadershipCorrespondence');

    app(MeetingAssignmentService::class)->assign($visitWithoutCorrespondence, $this->sekpriTeam, $this->sekpriStaff, $this->admin);

    $fallbackNotification = DatabaseNotification::query()
        ->where('notifiable_id', $this->sekpriUser->id)
        ->where('type', NotificationService::TYPE_MEETING_ASSIGNED)
        ->latest('id')
        ->firstOrFail();

    expect($fallbackNotification->data['url'])->toBe(route('visits.show', $visitWithoutCorrespondence));
});

test('unassigned notifications remain valid URLs for both SEKPRI and regular staff', function () {
    $visit = makeWalkInLeadershipVisit($this);
    $correspondence = $visit->leadershipCorrespondence()->firstOrFail();
    $assignments = app(MeetingAssignmentService::class);

    $assignments->assign($visit, $this->sekpriTeam, $this->sekpriStaff, $this->admin);
    $assignments->assign($visit->fresh(), $this->sekpriTeam, $this->otherSekpriStaff, $this->admin, 'Dialihkan ke piket lain');

    $sekpriUnassignedNotif = DatabaseNotification::query()
        ->where('notifiable_id', $this->sekpriUser->id)
        ->where('type', NotificationService::TYPE_MEETING_UNASSIGNED)
        ->sole();

    expect($sekpriUnassignedNotif->data['url'])->toBe(route('leadership-correspondences.show', $correspondence));

    // Previous SEKPRI can still follow the unassigned notification without hitting 403 or Admin layout
    $this->actingAs($this->sekpriUser)
        ->post(route('notifications.read', $sekpriUnassignedNotif))
        ->assertRedirect(route('leadership-correspondences.show', $correspondence));

    $this->actingAs($this->sekpriUser)
        ->get($sekpriUnassignedNotif->data['url'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'secretary'));

    // Regular staff unassigned notification keeps visits.show URL
    $generalVisit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->generalService->id,
        'team_id' => null,
        'staff_id' => null,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'ticket_lifecycle_version' => 1,
    ]);
    $assignments->assign($generalVisit, $this->generalTeam, $this->regularStaff, $this->admin);
    $assignments->unassign($generalVisit->fresh(), $this->admin, 'Lepas tugas');

    $staffUnassignedNotif = DatabaseNotification::query()
        ->where('notifiable_id', $this->regularStaffUser->id)
        ->where('type', NotificationService::TYPE_MEETING_UNASSIGNED)
        ->sole();

    expect($staffUnassignedNotif->data['url'])->toBe(route('visits.show', $generalVisit));
});

test('direct visits.show resolves accurate layout_variant for secretary, admin, front_office, staff, and visitor while preserving isolation', function () {
    $leadershipVisit = makeWalkInLeadershipVisit($this);
    app(MeetingAssignmentService::class)->assign($leadershipVisit, $this->sekpriTeam, $this->sekpriStaff, $this->admin);

    // Assigned SEKPRI -> secretary
    $this->actingAs($this->sekpriUser)
        ->get(route('visits.show', $leadershipVisit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('visits/show')
            ->where('layout_variant', 'secretary')
            ->where('transitions.can_verify', true)
        );

    // Administrator -> admin
    $this->actingAs($this->admin)
        ->get(route('visits.show', $leadershipVisit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'admin'));

    // Front Office -> front_office
    $this->actingAs($this->frontOffice)
        ->get(route('visits.show', $leadershipVisit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'front_office'));

    // Registered Visitor (owner) -> visitor
    $this->actingAs($this->visitorUser)
        ->get(route('visits.show', $leadershipVisit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'visitor'));

    // Regular Staff (assigned to general visit) -> staff
    $generalVisit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->generalService->id,
        'team_id' => null,
        'staff_id' => null,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'ticket_lifecycle_version' => 1,
    ]);
    app(MeetingAssignmentService::class)->assign($generalVisit, $this->generalTeam, $this->regularStaff, $this->admin);

    $this->actingAs($this->regularStaffUser)
        ->get(route('visits.show', $generalVisit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'staff'));

    // Unassigned SEKPRI PIC is still denied on visits.show
    $this->actingAs($this->otherSekpriUser)
        ->get(route('visits.show', $leadershipVisit))
        ->assertForbidden();
});

test('direct appointments.show resolves accurate layout_variant for secretary, admin, front_office, and staff while enforcing permissions', function () {
    $leadershipAppt = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->leadershipService->id,
        'team_id' => $this->sekpriTeam->id,
        'staff_id' => $this->sekpriStaff->id,
        'assigned_by' => $this->admin->id,
        'assigned_at' => now(),
        'status' => 'Pending',
        'scheduled_at' => now('Asia/Jakarta')->addDays(2),
    ]);

    // SEKPRI -> secretary
    $this->actingAs($this->sekpriUser)
        ->get(route('appointments.show', $leadershipAppt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointments/show')
            ->where('layout_variant', 'secretary')
        );

    // Administrator -> admin
    $this->actingAs($this->admin)
        ->get(route('appointments.show', $leadershipAppt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'admin'));

    // Front Office -> front_office
    $this->actingAs($this->frontOffice)
        ->get(route('appointments.show', $leadershipAppt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'front_office'));

    // Staff on assigned general appointment -> staff
    $generalAppt = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->generalService->id,
        'team_id' => $this->generalTeam->id,
        'staff_id' => $this->regularStaff->id,
        'assigned_by' => $this->admin->id,
        'assigned_at' => now(),
        'status' => 'Pending',
        'scheduled_at' => now('Asia/Jakarta')->addDays(2),
    ]);

    $this->actingAs($this->regularStaffUser)
        ->get(route('appointments.show', $generalAppt))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('layout_variant', 'staff'));

    // Revoking LeadershipCorrespondenceView denies SEKPRI access cleanly
    $role = Role::findByName(RoleName::LEADERSHIP_SECRETARY->value);
    $role->revokePermissionTo(PermissionName::LeadershipCorrespondenceView->value);
    $this->sekpriUser->unsetRelation('roles');

    $this->actingAs($this->sekpriUser)
        ->get(route('appointments.show', $leadershipAppt))
        ->assertForbidden();

    $this->actingAs($this->sekpriUser)
        ->get(route('leadership-correspondences.show', $leadershipAppt->leadershipCorrespondence))
        ->assertForbidden();

    $role->givePermissionTo(PermissionName::LeadershipCorrespondenceView->value);

    // Unprivileged user without permissions is forbidden everywhere
    $plainUser = User::factory()->create();
    $this->actingAs($plainUser)->get(route('appointments.show', $leadershipAppt))->assertForbidden();
    $this->actingAs($plainUser)->get(route('leadership-correspondences.show', $leadershipAppt->leadershipCorrespondence))->assertForbidden();
});
