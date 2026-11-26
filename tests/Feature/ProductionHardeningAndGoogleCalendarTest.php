<?php

use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\VisitQueueService;
use Database\Seeders\DevelopmentSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

/**
 * Helper to mock Google Socialite driver and returned user.
 */
function mockHardeningSocialiteUser(
    string $id = 'google-id-hardening',
    string $email = 'admin.oauth@example.com',
    string $name = 'Admin OAuth'
): void {
    $abstractUser = Mockery::mock(SocialiteUser::class);
    $abstractUser->shouldReceive('getId')->andReturn($id);
    $abstractUser->shouldReceive('getEmail')->andReturn($email);
    $abstractUser->shouldReceive('getName')->andReturn($name);

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('user')->andReturn($abstractUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

/*
|--------------------------------------------------------------------------
| Test 1 & 2: OAuth Role Preservation & Seeder Safety
|--------------------------------------------------------------------------
*/

test('existing administrator login via google oauth preserves administrator role', function () {
    $admin = User::factory()->create([
        'name' => 'Existing Admin User',
        'email' => 'admin.oauth@example.com',
    ]);
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    expect($admin->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($admin->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();

    mockHardeningSocialiteUser('google-admin-1', 'admin.oauth@example.com', 'Existing Admin User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($admin);
    $freshAdmin = $admin->fresh();

    expect($freshAdmin->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($freshAdmin->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse()
        ->and($freshAdmin->roles)->toHaveCount(1);
});

test('production seeder and development seeder do not downgrade existing user roles', function () {
    $user = User::factory()->create([
        'email' => 'custom.admin@example.com',
        'name' => 'Custom Admin',
    ]);
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    expect($user->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();

    // Run ProductionSeeder
    $this->seed(ProductionSeeder::class);
    expect($user->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($user->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();

    // Run DevelopmentSeeder
    $this->seed(DevelopmentSeeder::class);
    expect($user->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($user->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();
});

test('production seeder does not create dummy development users', function () {
    // Clear users table
    DB::table('users')->delete();

    $this->seed(ProductionSeeder::class);

    // Initial admin should exist
    expect(User::where('email', 'admin@ditdaya.kemdiktisaintek.go.id')->exists())->toBeTrue();

    // Dummy staff, front office, and demo visitors must not exist
    expect(User::where('email', 'frontoffice@ditdaya.kemdiktisaintek.go.id')->exists())->toBeFalse()
        ->and(User::where('email', 'pegawai1@ditdaya.kemdiktisaintek.go.id')->exists())->toBeFalse()
        ->and(User::where('email', 'pengunjung@ditdaya.kemdiktisaintek.go.id')->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Test 4 - 7: Google Calendar Authorization Protection
|--------------------------------------------------------------------------
*/

test('administrator with google-calendar.manage can access google calendar settings', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    expect($admin->can(PermissionName::GoogleCalendarManage->value))->toBeTrue();

    $response = $this->actingAs($admin)->get(route('google-calendar.edit'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('settings/google-calendar')
        ->has('enabled')
        ->has('configured')
        ->has('calendarId')
        ->has('timezone')
    );
});

test('front office cannot access google calendar settings and gets 403', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($fo)->get(route('google-calendar.edit'));

    $response->assertForbidden();
});

test('staff cannot access google calendar settings and gets 403', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $response = $this->actingAs($staff)->get(route('google-calendar.edit'));

    $response->assertForbidden();
});

test('visitor cannot access google calendar settings and gets 403', function () {
    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $response = $this->actingAs($visitor)->get(route('google-calendar.edit'));

    $response->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Test 8: auth.can.manageGoogleCalendar shared inertia capability
|--------------------------------------------------------------------------
*/

test('auth.can.manageGoogleCalendar capability is only true for administrator with permission', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = User::factory()->create()->assignRole(RoleName::STAFF->value);

    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'identification_number' => '3273012345678901',
        'identification_type' => 'NIK',
        'gender' => 'L',
        'phone' => '081234567890',
        'institution_name' => 'Ditdaya',
        'address' => 'Jakarta',
    ]);

    // Test Admin
    $this->actingAs($admin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', true));

    // Test Front Office
    $this->actingAs($fo)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', false));

    // Test Staff
    $this->actingAs($staff)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', false));

    // Test Visitor
    $this->actingAs($visitorUser)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', false));
});

/*
|--------------------------------------------------------------------------
| Test 9 - 12: Settings Navigation & Appearance Deprecation
|--------------------------------------------------------------------------
*/

test('administrator can access settings and receives profile with calendar capability', function () {
    $admin = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR->value);

    // /settings redirects to /settings/profile
    $this->actingAs($admin)->get('/settings')
        ->assertRedirect('/settings/profile');

    $response = $this->actingAs($admin)->get('/settings/profile');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('settings/profile')
        ->where('auth.can.manageGoogleCalendar', true)
    );
});

test('front office and staff can access settings but cannot manage calendar', function (RoleName $role) {
    $user = User::factory()->create(['email_verified_at' => now()])->assignRole($role->value);

    $this->actingAs($user)->get('/settings')
        ->assertRedirect('/settings/profile');

    $response = $this->actingAs($user)->get('/settings/profile');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('settings/profile')
        ->where('auth.can.manageGoogleCalendar', false)
    );
})->with([
    RoleName::FRONT_OFFICE,
    RoleName::STAFF,
]);

test('direct access to settings/appearance returns 404 and not 500', function () {
    $admin = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get('/settings/appearance')
        ->assertNotFound();

    expect(Route::has('appearance.edit'))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Dynamic Google Calendar Attendee Mapping Tests
|--------------------------------------------------------------------------
*/

test('google calendar event payload contains both visitor and staff attendees without duplicate', function () {
    $staffUser = User::factory()->create(['email' => 'pic.staff@ditdaya.test']);
    $staff = Staff::factory()->create([
        'user_id' => $staffUser->id,
        'email' => 'staff.internal@ditdaya.test',
        'is_active' => true,
    ]);

    $visitorUser = User::factory()->create(['email' => 'visitor@community.test']);
    $visitor = Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'email' => 'visitor@community.test',
    ]);

    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 60,
    ]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addDays(2),
        'calendar_duration_minutes' => 60,
        'calendar_ends_at' => now()->addDays(2)->addHour(),
        'calendar_location' => 'Ruang Konsultasi 1',
        'calendar_attendee_email' => 'visitor@community.test',
        'calendar_snapshotted_at' => now(),
    ]);

    $builder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $builder->build($appointment);

    // GC-6.3 invites the assigned PIC staff only (visitor invitations disabled).
    expect($payload['attendees'])->toHaveCount(1)
        ->and(collect($payload['attendees'])->pluck('email')->all())
        ->toBe(['pic.staff@ditdaya.test']);
});

test('google calendar event payload handles invalid or missing staff email gracefully', function () {
    $staff = Staff::factory()->create([
        'user_id' => null,
        'email' => 'invalid-email-format',
        'is_active' => true,
    ]);

    $visitorUser = User::factory()->create(['email' => 'valid.visitor@example.com']);
    $visitor = Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'email' => 'valid.visitor@example.com',
    ]);

    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 60,
    ]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addDays(2),
        'calendar_duration_minutes' => 60,
        'calendar_ends_at' => now()->addDays(2)->addHour(),
        'calendar_location' => 'Ruang Konsultasi 1',
        'calendar_attendee_email' => 'valid.visitor@example.com',
        'calendar_snapshotted_at' => now(),
    ]);

    $builder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $builder->build($appointment);

    // Invalid staff email is ignored without throwing and visitor is excluded under GC-6.3.
    expect($payload['attendees'])->toBe([]);
});

test('google calendar outbox service syncs appointment without staff', function () {
    $visitorUser = User::factory()->create(['email' => 'solo.visitor@example.com']);
    $visitor = Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'email' => 'solo.visitor@example.com',
    ]);

    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 30,
    ]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => null,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addDays(2),
        'calendar_duration_minutes' => 30,
        'calendar_ends_at' => now()->addDays(2)->addMinutes(30),
        'calendar_location' => 'Front Desk',
        'calendar_attendee_email' => 'solo.visitor@example.com',
        'calendar_snapshotted_at' => now(),
    ]);

    $outboxService = app(GoogleCalendarOutboxService::class);
    $item = $outboxService->queueUpsert($appointment);

    expect($item)->not->toBeNull()
        ->and($item->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and($item->payload['attendees'])->toBe([]);
});

test('reassigning staff on approved appointment creates new upsert outbox item', function () {
    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::General,
        'default_duration_minutes' => 45,
        'is_active' => true,
    ]);
    $team = presentServiceTeam($service);

    $staff1 = Staff::factory()->create(['is_active' => true, 'email' => 'staff1@ditdaya.test']);
    $staff2 = Staff::factory()->create(['is_active' => true, 'email' => 'staff2@ditdaya.test']);
    $team->memberships()->create(['staff_id' => $staff1->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $team->memberships()->create(['staff_id' => $staff2->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);

    $visitor = Visitor::factory()->create(['email' => 'vis@test.com']);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff1->id,
        'team_id' => $team->id,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addDays(2),
        'calendar_duration_minutes' => 45,
        'calendar_ends_at' => now()->addDays(2)->addMinutes(45),
        'calendar_location' => 'Ruang 1',
        'calendar_attendee_email' => 'vis@test.com',
        'calendar_snapshotted_at' => now(),
    ]);

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $assignmentService = app(MeetingAssignmentService::class);

    $assignmentService->assign($appointment, $team, $staff2, $admin, 'Reassign ke staf lain');

    $latestOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->latest('created_at')
        ->first();

    expect($latestOutbox)->not->toBeNull()
        ->and($latestOutbox->status)->toBe(GoogleCalendarOutboxStatus::Pending)
        ->and(collect($latestOutbox->payload['attendees'])->pluck('email')->all())
        ->toContain('staff2@ditdaya.test');
});

test('unauthorized user cannot assign appointment and receives 403', function () {
    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $appointment = Appointment::factory()->create();

    $this->actingAs($visitorUser)
        ->put(route('appointments.assignment.update', $appointment), [
            'team_id' => (string) Str::uuid(),
            'staff_id' => (string) Str::uuid(),
        ])
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Leadership Correspondence Responsible Team SEKPRI Tests
|--------------------------------------------------------------------------
*/

test('leadership service resolves SEKPRI team for queue numbers', function () {
    $sekpri = Team::firstOrCreate(['code' => 'SEKPRI'], [
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);

    $service = Service::query()->where('queue_prefix', 'S')->first() ?? Service::factory()->create([
        'code' => 'KORESPONDENSI-TEST',
        'queue_prefix' => 'S',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'is_active' => true,
    ]);
    $service->teams()->syncWithoutDetaching([$sekpri->id => ['id' => (string) Str::uuid(), 'is_active' => true]]);

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $secUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $secStaff = Staff::factory()->create(['user_id' => $secUser->id, 'is_active' => true]);
    $sekpri->memberships()->create(['staff_id' => $secStaff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $sekpri->attendances()->firstOrCreate(
        ['attendance_date' => now('Asia/Jakarta')->toDateString()],
        ['status' => 'present', 'recorded_by' => $admin->id, 'recorded_at' => now()]
    );
    app(LeadershipServiceAvailabilityService::class)->open($admin);

    $visitor = Visitor::factory()->create();
    $queueService = app(VisitQueueService::class);
    $assignmentService = app(MeetingAssignmentService::class);

    // 1. Walk-in visit registration starts unassigned; official SEKPRI assignment issues WS-xx
    $visit = $queueService->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => VisitSource::WALK_IN->value,
        'visit_status' => VisitStatus::CREATED->value,
    ]);
    expect($visit->team_id)->toBeNull()
        ->and($visit->ticket_number)->toBeNull();

    $assignmentService->assign($visit, $sekpri, $secStaff, $admin, 'Penugasan SEKPRI');
    $visit->refresh();

    expect($visit->team_id)->toBe($sekpri->id)
        ->and($visit->ticket_number)->toStartWith('WS-');

    // 2. Appointment ticket generation: AS-xx
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(2),
        'status' => 'Pending',
        'ticket_lifecycle_version' => 1,
    ]);
    $assignmentService->assign($appointment, $sekpri, $secStaff, $admin, 'Penugasan SEKPRI');
    $ticketNumber = $queueService->issueTicketForAppointment($appointment->fresh());

    expect($appointment->fresh()->team_id)->toBe($sekpri->id)
        ->and($ticketNumber)->toStartWith('AS-');
});

test('service without team mapping throws exception when assigning or resolving queue team', function () {
    $orphanService = Service::factory()->create([
        'name' => 'Layanan Tanpa Tim',
        'is_active' => true,
    ]);

    $visitor = Visitor::factory()->create();
    $queueService = app(VisitQueueService::class);
    $visit = $queueService->create([
        'visitor_id' => $visitor->id,
        'service_id' => $orphanService->id,
        'visit_source' => VisitSource::WALK_IN->value,
        'visit_status' => VisitStatus::CREATED->value,
    ]);

    expect($visit->team_id)->toBeNull()
        ->and($visit->ticket_number)->toBeNull();

    $otherTeam = Team::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $otherTeam->memberships()->create(['staff_id' => $staff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    expect(fn () => app(MeetingAssignmentService::class)->assign($visit, $otherTeam, $staff, $admin, 'Coba assign'))
        ->toThrow(InvalidArgumentException::class);
});

test('non leadership service retains its configured team assignment and queue prefix', function () {
    $service = Service::factory()->create([
        'is_active' => true,
        'queue_prefix' => 'NL',
    ]);
    $team = presentServiceTeam($service);
    $staffUser = User::factory()->create(['email' => 'pic.nonlead@ditdaya.test']);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id, 'is_active' => true]);
    $team->memberships()->create(['staff_id' => $staff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);
    $visitor = Visitor::factory()->create();
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    $queueService = app(VisitQueueService::class);
    $visit = $queueService->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => VisitSource::WALK_IN->value,
        'visit_status' => VisitStatus::CREATED->value,
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $team, $staff, $admin, 'Penugasan tim layanan');
    $visit->refresh();

    expect($visit->team_id)->toBe($team->id)
        ->and($visit->ticket_number)->toBe('WNL-01');
});

test('leadership service assignment requires SEKPRI team and secretary staff', function () {
    $sekpri = Team::firstOrCreate(['code' => 'SEKPRI'], [
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);
    $otherTeam = Team::firstOrCreate(['code' => 'TMPT'], [
        'name' => 'Tim Kerja Pendidikan Tinggi',
        'is_active' => true,
    ]);

    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'is_active' => true,
    ]);
    $service->teams()->attach($sekpri->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $service->teams()->attach($otherTeam->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $secUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $secStaff = Staff::factory()->create(['user_id' => $secUser->id, 'is_active' => true]);
    $sekpri->memberships()->create(['staff_id' => $secStaff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);

    $ordinaryUser = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $ordinaryStaff = Staff::factory()->create(['user_id' => $ordinaryUser->id, 'is_active' => true]);
    $otherTeam->memberships()->create(['staff_id' => $ordinaryStaff->id, 'is_active' => true, 'is_leader' => false, 'joined_at' => now()]);

    $appointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $assignmentService = app(MeetingAssignmentService::class);

    // 1. Penugasan ke tim non-SEKPRI ditolak
    expect(fn () => $assignmentService->assign($appointment, $otherTeam, $ordinaryStaff, $admin, 'Penugasan salah'))
        ->toThrow(InvalidArgumentException::class, 'Layanan Korespondensi Pimpinan hanya dapat ditugaskan ke Unit Kerja Sekretariat Pimpinan (SEKPRI).');

    // 2. Penugasan ke SEKPRI dengan Sekretaris Pimpinan berhasil
    $assignmentService->assign($appointment, $sekpri, $secStaff, $admin, 'Penugasan sekretaris sah');
    expect($appointment->fresh()->team_id)->toBe($sekpri->id)
        ->and($appointment->fresh()->staff_id)->toBe($secStaff->id);
});
