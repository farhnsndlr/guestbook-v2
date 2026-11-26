<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('front office cannot access user management or kelola jabatan or master data', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = User::factory()->create();
    $position = Position::factory()->create();

    // User Management
    $this->actingAs($fo)->get(route('users.index'))->assertForbidden();
    $this->actingAs($fo)->get(route('users.create'))->assertForbidden();
    $this->actingAs($fo)->post(route('users.store'), [])->assertForbidden();
    $this->actingAs($fo)->get(route('users.edit', $targetUser))->assertForbidden();
    $this->actingAs($fo)->put(route('users.update', $targetUser), [])->assertForbidden();
    $this->actingAs($fo)->post(route('users.role', $targetUser), ['role' => 'Staff'])->assertForbidden();

    // Positions (Kelola Jabatan)
    $this->actingAs($fo)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($fo)->get(route('positions.create'))->assertForbidden();
    $this->actingAs($fo)->post(route('positions.store'), ['name' => 'Test'])->assertForbidden();
    $this->actingAs($fo)->delete(route('positions.destroy', $position))->assertForbidden();

    // Staff master data
    $this->actingAs($fo)->get(route('staff.index'))->assertForbidden();
    $this->actingAs($fo)->get(route('services.index'))->assertForbidden();
    // Teams are read-only for Front Office in Stage 2
    $this->actingAs($fo)->get(route('teams.index'))->assertOk();
    $this->actingAs($fo)->get(route('teams.create'))->assertForbidden();
});

test('front office can view all appointments across all staff but cannot approve reject reschedule', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $staff1 = Staff::factory()->create();
    $staff2 = Staff::factory()->create();

    $apt1 = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff1->id, 'status' => 'Pending']);
    $apt2 = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff2->id, 'status' => 'Pending']);

    // Universal view
    $response = $this->actingAs($fo)->get(route('appointments.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('appointments/index')
        ->has('appointments.data', 2)
        ->where('layout_variant', 'front_office')
    );

    // Can view detail
    $this->actingAs($fo)->get(route('appointments.show', $apt1))->assertOk();
    $this->actingAs($fo)->get(route('appointments.show', $apt2))->assertOk();

    // Cannot approve
    $this->actingAs($fo)->post(route('appointments.approve', $apt1))->assertForbidden();
    // Cannot reject
    $this->actingAs($fo)->post(route('appointments.reject', $apt1), ['reason' => 'Test'])->assertForbidden();
    // Cannot reschedule
    $this->actingAs($fo)->post(route('appointments.reschedule', $apt1), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i:s')])->assertForbidden();
    // Cannot delete
    $this->actingAs($fo)->delete(route('appointments.destroy', $apt1))->assertForbidden();

    // Can mark no-show when approved
    $aptApproved = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff1->id, 'status' => 'Approved']);
    $this->actingAs($fo)->post(route('appointments.no-show', $aptApproved))->assertRedirect();
    expect($aptApproved->fresh()->status)->toBe('No Show');
});

test('front office has universal access to visits and can run full operational workflow', function () {
    Storage::fake('assignment-letters');

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create([
        'team_id' => $team->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $staff1 = Staff::factory()->create(['is_active' => true]);
    $staff2 = Staff::factory()->create(['is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff1->id, 'is_active' => true]);

    $visit1 = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff1->id,
        'assigned_by' => $fo->id,
        'assigned_at' => now(),
        'visit_status' => 'Created',
    ]);
    $path = "assignment-letters/fo-visit-{$visit1->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $visit1->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    $visit2 = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff2->id, 'visit_status' => 'Created']);

    // Universal list
    $response = $this->actingAs($fo)->get(route('visits.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visits/index')
        ->has('visits.data', 2)
        ->where('layout_variant', 'front_office')
    );

    // Can view detail
    $this->actingAs($fo)->get(route('visits.show', $visit1))->assertOk();
    $this->actingAs($fo)->get(route('visits.show', $visit2))->assertOk();

    // Verify
    $this->actingAs($fo)->post(route('visits.verify', $visit1))->assertRedirect();
    expect($visit1->fresh()->visit_status)->toBe('Verified');

    expect(Route::has('visits.check-in'))->toBeFalse()
        ->and(Route::has('visits.waiting'))->toBeFalse();

    // Start service
    $this->actingAs($fo)->post(route('visits.start-service', $visit1))->assertRedirect();
    expect($visit1->fresh()->visit_status)->toBe('In Service');

    // Complete service
    $this->actingAs($fo)->post(route('visits.complete', $visit1))->assertRedirect();
    expect($visit1->fresh()->visit_status)->toBe('Completed');

    // Front office cannot delete visits
    $this->actingAs($fo)->delete(route('visits.destroy', $visit1))->assertForbidden();
});

test('front office uses monitoring and legacy feedback deletion stays unavailable', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($fo)->get(route('feedback.redirect'))
        ->assertRedirect(route('service-monitoring.index'));
    $this->actingAs($fo)->get(route('service-monitoring.index'))->assertOk();
    expect(Route::has('feedback.destroy'))->toBeFalse();
});

test('front office dashboard is operational-oriented without evaluation chart', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $staff1 = Staff::factory()->create();
    $staff2 = Staff::factory()->create();

    Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff1->id, 'status' => 'Pending', 'scheduled_at' => now()]);
    Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff2->id, 'status' => 'Rejected', 'scheduled_at' => now()]);
    Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff1->id, 'visit_status' => 'Waiting', 'arrived_at' => now()]);
    Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10), 'staff_id' => $staff2->id, 'visit_status' => 'In Service', 'arrived_at' => now()]);

    $response = $this->actingAs($fo)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('layout_variant', 'front_office')
        ->where('summary.total_appointments', 2)
        ->where('summary.total_visits', 2)
        ->where('summary.waiting', 2) // 1 pending apt + 1 waiting visit
        ->where('summary.in_service', 1)
        ->where('summary.rejected', 1)
        ->missing('feedbackByTeam')
    );
});
