<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    // Dashboard access requires the DASHBOARD_VIEW capability; a role-less
    // user is denied the global operational dashboard.
    $response = $this->get(route('dashboard'));
    $response->assertForbidden();
});

test('registered visitor sees visitor dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->get(route('dashboard'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/visitor')
        ->has('latestAppointments')
    );
});

test('daily dashboard scopes all employee data to authenticated employee and active date', function () {
    Carbon::setTestNow('2026-09-06 09:00:00 Asia/Jakarta');
    $employeeA = User::factory()->create();
    $employeeA->assignRole(RoleName::STAFF->value);
    $staffA = Staff::factory()->create(['user_id' => $employeeA->id, 'email' => $employeeA->email]);
    $employeeB = User::factory()->create();
    $employeeB->assignRole(RoleName::STAFF->value);
    $staffB = Staff::factory()->create(['user_id' => $employeeB->id, 'email' => $employeeB->email]);

    Appointment::factory()->create(['staff_id' => $staffA->id, 'scheduled_at' => '2026-09-06 03:00:00']);
    Appointment::factory()->create(['staff_id' => $staffA->id, 'scheduled_at' => '2026-09-05 03:00:00']);
    Appointment::factory()->count(2)->create(['staff_id' => $staffB->id, 'scheduled_at' => '2026-09-06 03:00:00']);
    $visitTime = Carbon::parse('2026-09-06 10:00:00', 'Asia/Jakarta')->utc();
    Visit::factory()->create(['staff_id' => $staffA->id, 'arrived_at' => $visitTime, 'queue_date' => '2026-09-06', 'queue_type' => 'walk_in', 'queue_number' => 1]);
    Visit::factory()->create(['staff_id' => $staffB->id, 'arrived_at' => $visitTime]);

    $this->actingAs($employeeA)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-06')
            ->where('summary.total_appointments', 1)
            ->where('summary.total_visits', 1)
            ->has('latestAppointments', 1)
            ->has('latestVisits', 1));

    $this->actingAs($employeeA)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-05')
            ->where('summary.total_appointments', 1)
            ->where('summary.total_visits', 0));
});

test('employee id request manipulation is rejected and cannot expose another employee data', function () {
    $employee = User::factory()->create();
    $employee->assignRole(RoleName::STAFF->value);
    Staff::factory()->create(['user_id' => $employee->id]);

    $this->actingAs($employee)->get(route('dashboard', ['employee_id' => Staff::factory()->create()->id]))
        ->assertSessionHasErrors('employee_id');
});

test('employee calendar contains only their assigned activity', function () {
    $employee = User::factory()->create();
    $employee->assignRole(RoleName::STAFF->value);
    $ownStaff = Staff::factory()->create(['user_id' => $employee->id]);
    $otherStaff = Staff::factory()->create();
    $ownAppointment = Appointment::factory()->create(['staff_id' => $ownStaff->id, 'scheduled_at' => '2026-09-06 03:00:00']);
    Appointment::factory()->create(['staff_id' => $otherStaff->id, 'scheduled_at' => '2026-09-06 03:00:00']);

    $this->actingAs($employee)->get(route('dashboard.calendar', ['month' => '2026-09']))
        ->assertOk()
        ->assertJsonCount(1, 'events')
        ->assertJsonPath('events.0.id', $ownAppointment->id);
});

test('admin sees operational dashboard', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->has('summary')
        ->has('latestVisits')
        ->missing('analytics')
        ->missing('monitoringInsight')
        ->missing('feedbackByTeam')
    );
});
