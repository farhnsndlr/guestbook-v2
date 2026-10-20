<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\AssignmentValidationService;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\StaffSeeder;
use Database\Seeders\TeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->teamA = Team::factory()->create([
        'code' => 'TEAMA',
        'name' => 'Tim Layanan A',
        'is_active' => true,
    ]);

    $this->teamB = Team::factory()->create([
        'code' => 'TEAMB',
        'name' => 'Tim Layanan B',
        'is_active' => true,
    ]);

    $this->service = Service::factory()->create([
        'name' => 'Layanan Utama',
        'workflow_type' => ServiceWorkflowType::General,
        'owner_team_id' => $this->teamA->id,
        'is_active' => true,
    ]);

    $this->service->teams()->syncWithoutDetaching([
        $this->teamA->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);

    $this->staffUserA = User::factory()->create();
    $this->staffUserA->assignRole(RoleName::STAFF->value);

    $this->staffA = Staff::factory()->create([
        'user_id' => $this->staffUserA->id,
        'name' => 'Staff Tim A',
        'email' => 'staffA@example.com',
        'is_active' => true,
    ]);

    $this->teamA->staff()->attach($this->staffA->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);

    $this->staffA->services()->attach($this->service);

    $this->staffUserB = User::factory()->create();
    $this->staffUserB->assignRole(RoleName::STAFF->value);

    $this->staffB = Staff::factory()->create([
        'user_id' => $this->staffUserB->id,
        'name' => 'Staff Tim B',
        'email' => 'staffB@example.com',
        'is_active' => true,
    ]);

    $this->teamB->staff()->attach($this->staffB->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
});

test('service without owner team cannot assign', function () {
    $orphanService = Service::factory()->create([
        'name' => 'Layanan Yatim',
        'is_active' => true,
    ]);

    $validationService = app(AssignmentValidationService::class);
    expect($validationService->canAssign($orphanService, $this->teamA, $this->staffA))->toBeFalse();

    $visit = Visit::factory()->create([
        'service_id' => $orphanService->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->admin)->put(route('visits.assignment.update', $visit), [
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
});

test('service with owner team resolves properly and can assign', function () {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $validationService = app(AssignmentValidationService::class);
    expect($validationService->canAssign($this->service, $this->teamA, $this->staffA))->toBeTrue();

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->admin)->put(route('visits.assignment.update', $visit), [
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasNoErrors();
    $visit->refresh();
    expect($visit->team_id)->toBe($this->teamA->id)
        ->and($visit->staff_id)->toBe($this->staffA->id);
});

test('staff outside team cannot assign and yields error', function () {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    // staffB is in teamB, but teamA is the owner team
    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->admin)->put(route('visits.assignment.update', $visit), [
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffB->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
});

test('staff inactive cannot assign', function () {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $this->staffA->update(['is_active' => false]);

    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->admin)->put(route('visits.assignment.update', $visit), [
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
});

test('assignment options only return allowed team members', function () {
    TeamAttendance::factory()->create([
        'team_id' => $this->teamA->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create(['service_id' => $this->service->id]);

    $response = $this->actingAs($this->frontOffice)->getJson(route('visits.assignment-options', $visit));

    $response->assertOk();
    $data = $response->json();

    expect($data['owner_team']['id'])->toBe($this->teamA->id)
        ->and($data['teams'])->toHaveCount(1)
        ->and($data['teams'][0]['id'])->toBe($this->teamA->id)
        ->and(collect($data['teams'][0]['staff'])->pluck('id'))->toContain($this->staffA->id)
        ->and(collect($data['teams'][0]['staff'])->pluck('id'))->not->toContain($this->staffB->id);
});

test('approval fails if assignment invalid', function () {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffB->id, // invalid: staffB is not member of teamA
        'status' => 'Pending',
    ]);

    $workflowService = app(AppointmentWorkflowService::class);

    expect(fn () => $workflowService->approve($appointment, 'Approved', $this->admin))
        ->toThrow(InvalidArgumentException::class);
});

test('google calendar payload includes assigned staff email', function () {
    $visitor = Visitor::factory()->create(['email' => 'visitor@example.com']);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'visitor_id' => $visitor->id,
        'status' => 'Approved',
        'calendar_snapshotted_at' => now(),
        'calendar_duration_minutes' => 60,
        'calendar_ends_at' => now()->addMinutes(60),
        'calendar_location' => 'Ruang Rapat Utama',
        'calendar_attendee_email' => 'visitor@example.com',
        'scheduled_at' => now()->addDay(),
    ]);

    $builder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $builder->build($appointment);

    $emails = collect($payload['attendees'])->pluck('email')->all();
    expect($emails)->toContain($this->staffUserA->email)
        ->and($emails)->not->toContain('visitor@example.com');
});

test('reassignment creates calendar outbox update', function () {
    config(['google-calendar.enabled' => true]);

    $visitor = Visitor::factory()->create(['email' => 'visitor@example.com']);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'visitor_id' => $visitor->id,
        'status' => 'Approved',
        'calendar_snapshotted_at' => now(),
        'calendar_duration_minutes' => 60,
        'calendar_ends_at' => now()->addMinutes(60),
        'calendar_location' => 'Ruang Rapat Utama',
        'calendar_attendee_email' => 'visitor@example.com',
        'scheduled_at' => now()->addDay(),
    ]);

    // Create another active member in teamA
    $staffUserA2 = User::factory()->create();
    $staffUserA2->assignRole(RoleName::STAFF->value);
    $staffA2 = Staff::factory()->create([
        'user_id' => $staffUserA2->id,
        'name' => 'Staff Tim A2',
        'email' => 'staffA2@example.com',
        'is_active' => true,
    ]);
    $this->teamA->staff()->attach($staffA2->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);

    $staffA2->services()->attach($this->service);
    $initialCount = GoogleCalendarOutboxItem::count();

    $assignmentService = app(MeetingAssignmentService::class);
    $assignmentService->assign($appointment, $this->teamA, $staffA2, $this->admin, 'Rotasi petugas');

    expect(GoogleCalendarOutboxItem::count())->toBeGreaterThan($initialCount);
    $latestOutbox = GoogleCalendarOutboxItem::latest('id')->first();
    expect($latestOutbox->appointment_id)->toBe($appointment->id)
        ->and($latestOutbox->operation->value)->toBe('upsert');
});

test('running seeder twice does not duplicate membership', function () {
    $this->seed(TeamSeeder::class);
    $this->seed(ServiceSeeder::class);
    $this->seed(StaffSeeder::class);

    $countTeams = Team::count();
    $countServices = Service::count();
    $countStaff = Staff::count();
    $countMemberships = DB::table('team_memberships')->count();
    $countTeamServices = DB::table('team_service')->count();

    // Run again
    $this->seed(TeamSeeder::class);
    $this->seed(ServiceSeeder::class);
    $this->seed(StaffSeeder::class);

    expect(Team::count())->toBe($countTeams)
        ->and(Service::count())->toBe($countServices)
        ->and(Staff::count())->toBe($countStaff)
        ->and(DB::table('team_memberships')->count())->toBe($countMemberships)
        ->and(DB::table('team_service')->count())->toBe($countTeamServices);
});
