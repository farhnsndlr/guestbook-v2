<?php

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function dashSetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    return [$visitor, $staff, $service];
}

function dashCreateStaffOperationalData(Staff $staff, string $label): array
{
    $visitor = Visitor::factory()->create(['name' => "Visitor {$label}"]);
    $service = Service::factory()->create(['is_active' => true, 'name' => "Service {$label}"]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now(),
        'purpose' => "Appointment {$label}",
        'status' => 'No Show',
    ]);

    $visit = Visit::factory()->walkIn()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => 'Waiting',
        'notes' => "Visit {$label}",
    ]);

    $feedback = Feedback::factory()->create([
        'visit_id' => $visit->id,
        'rating' => 5,
        'comment' => "Feedback {$label}",
    ]);

    return [$appointment, $visit, $feedback];
}

function dashCreateStaffUser(string $name): array
{
    $user = User::factory()->create(['name' => $name]);
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'user_id' => $user->id,
        'name' => $name,
        'is_active' => true,
    ]);

    return [$user, $staff];
}

function dashCreateTeamFeedback(Position $position, int $count): void
{
    $staff = Staff::factory()->create(['position_id' => $position->id]);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create();

    foreach (range(1, $count) as $index) {
        $visit = Visit::factory()->completed()->create([
            'visitor_id' => $visitor->id,
            'staff_id' => $staff->id,
            'service_id' => $service->id,
        ]);

        Feedback::factory()->create(['visit_id' => $visit->id]);
    }
}

test('dashboard loads for authenticated users', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('dashboard/index'));
});

test('dashboard requires authentication', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('dashboard shows correct visit count', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Visit::factory()->walkIn()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);
    Visit::factory()->walkIn()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_visits', 2)
        ->where('summary.walk_in_today', 2),
    );
});

test('dashboard shows waiting and in-service counts', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'visit_status' => 'Waiting', 'visit_source' => 'Walk-in']);
    Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'visit_status' => 'In Service', 'visit_source' => 'Walk-in']);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->where('summary.waiting', 1)->where('summary.in_service', 1));
});

test('dashboard shows latest appointments', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Appointment::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->has('latestAppointments', 1));
});

test('dashboard shows latest visits', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->has('latestVisits', 1));
});

test('primary statistics use the same scoped records as the latest sections', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => AppointmentStatus::PENDING->value,
        'scheduled_at' => now()->subMonth(),
        'created_at' => now()->subMonth(),
    ]);
    $completedVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'created_at' => now()->subMonth(),
        'completed_at' => now()->subMonth(),
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_visits', 1)
            ->where('summary.total_appointments', 1)
            ->where('summary.waiting', 1)
            ->where('summary.completed', 1)
            ->where('latestAppointments.0.id', $appointment->id)
            ->where('latestVisits.0.id', $completedVisit->id),
        );

    Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => VisitStatus::WAITING->value,
        'created_at' => now()->subWeeks(2),
    ]);
    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => AppointmentStatus::APPROVED->value,
        'scheduled_at' => now()->subWeeks(2),
        'created_at' => now()->subWeeks(2),
    ]);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_visits', 2)
            ->where('summary.total_appointments', 2)
            ->where('summary.waiting', 2)
            ->where('summary.completed', 1)
            ->has('latestAppointments', 2)
            ->has('latestVisits', 2),
        );
});

test('primary statistics are zero when the scoped database is empty', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_visits', 0)
            ->where('summary.total_appointments', 0)
            ->where('summary.waiting', 0)
            ->where('summary.completed', 0)
            ->has('latestAppointments', 0)
            ->has('latestVisits', 0),
        );
});

test('dashboard shows latest feedback', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    $visit = Visit::factory()->completed()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->has('latestFeedback', 1));
});

test('administrator receives the top five teams aggregated by feedback count', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $positionCounts = [
        'Jabatan Alpha' => 5,
        'Jabatan Beta' => 5,
        'Jabatan Gamma' => 4,
        'Jabatan dengan Nama yang Sangat Panjang untuk Visualisasi' => 3,
        'Jabatan Epsilon' => 2,
        'Jabatan Zeta' => 1,
    ];

    foreach ($positionCounts as $positionName => $count) {
        $position = Position::factory()->create(['name' => $positionName]);
        dashCreateTeamFeedback($position, $count);
    }

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('feedbackByTeam', [
                ['team' => 'Jabatan Alpha', 'count' => 5],
                ['team' => 'Jabatan Beta', 'count' => 5],
                ['team' => 'Jabatan Gamma', 'count' => 4],
                ['team' => 'Jabatan dengan Nama yang Sangat Panjang untuk Visualisasi', 'count' => 3],
                ['team' => 'Jabatan Epsilon', 'count' => 2],
            ]),
        );
});

test('administrator feedback aggregation excludes soft deleted records', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $position = Position::factory()->create(['name' => 'Jabatan Valid']);
    $staff = Staff::factory()->create(['position_id' => $position->id]);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create();

    $validVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);
    Feedback::factory()->create(['visit_id' => $validVisit->id]);

    $deletedFeedbackVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);
    Feedback::factory()->create(['visit_id' => $deletedFeedbackVisit->id])->delete();

    $deletedVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);
    Feedback::factory()->create(['visit_id' => $deletedVisit->id]);
    $deletedVisit->delete();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('feedbackByTeam', [
                ['team' => 'Jabatan Valid', 'count' => 1],
            ]),
        );
});

test('administrator receives an empty feedback aggregation when no feedback exists', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('feedbackByTeam', []));
});

test('staff does not receive or execute the feedback by team aggregation', function () {
    [$user, $staff] = dashCreateStaffUser('Scoped Staff');
    dashCreateStaffOperationalData($staff, 'Scoped');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->missing('feedbackByTeam'));

    $aggregationQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $query) => str_contains(strtolower($query), 'feedback_count'));

    expect($aggregationQueries)->toBeEmpty();
});

test('administrator receives global dashboard data', function () {
    [, $staffA] = dashCreateStaffUser('Staff A');
    [, $staffB] = dashCreateStaffUser('Staff B');
    dashCreateStaffOperationalData($staffA, 'A');
    dashCreateStaffOperationalData($staffB, 'B');

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('summary.total_visits', 2)
        ->where('summary.total_appointments', 2)
        ->where('summary.walk_in_today', 2)
        ->where('summary.waiting', 2)
        ->where('summary.no_show', 2)
        ->has('latestAppointments', 2)
        ->has('latestVisits', 2)
        ->has('latestFeedback', 2)
        ->has('feedbackByTeam', 2),
    );
});

test('front office receives global dashboard data', function () {
    [, $staffA] = dashCreateStaffUser('Staff A');
    [, $staffB] = dashCreateStaffUser('Staff B');
    dashCreateStaffOperationalData($staffA, 'A');
    dashCreateStaffOperationalData($staffB, 'B');

    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($frontOffice)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('summary.total_visits', 2)
        ->where('summary.total_appointments', 2)
        ->has('latestAppointments', 2)
        ->has('latestVisits', 2)
        ->has('latestFeedback', 2)
        ->missing('feedbackByTeam'),
    );
});

test('staff receives only assigned dashboard data', function () {
    [$userA, $staffA] = dashCreateStaffUser('Staff A');
    [, $staffB] = dashCreateStaffUser('Staff B');
    [$appointmentA, $visitA, $feedbackA] = dashCreateStaffOperationalData($staffA, 'A');
    dashCreateStaffOperationalData($staffB, 'B');

    $response = $this->actingAs($userA)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('summary.total_visits', 1)
        ->where('summary.total_appointments', 1)
        ->where('summary.walk_in_today', 1)
        ->where('summary.waiting', 1)
        ->where('summary.no_show', 1)
        ->where('staff_profile_linked', true)
        ->has('latestAppointments', 1)
        ->where('latestAppointments.0.id', $appointmentA->id)
        ->where('latestAppointments.0.purpose', 'Appointment A')
        ->has('latestVisits', 1)
        ->where('latestVisits.0.id', $visitA->id)
        ->where('latestVisits.0.notes', 'Visit A')
        ->has('latestFeedback', 1)
        ->where('latestFeedback.0.id', $feedbackA->id)
        ->where('latestFeedback.0.comment', 'Feedback A')
        ->missing('feedbackByTeam'),
    );
});

test('staff without linked staff profile receives no dashboard records', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, $otherStaff] = dashCreateStaffUser('Staff B');
    dashCreateStaffOperationalData($otherStaff, 'B');

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('summary.total_visits', 0)
        ->where('summary.total_appointments', 0)
        ->where('summary.walk_in_today', 0)
        ->where('summary.waiting', 0)
        ->where('summary.in_service', 0)
        ->where('summary.completed', 0)
        ->where('summary.no_show', 0)
        ->where('staff_profile_linked', false)
        ->has('latestAppointments', 0)
        ->has('latestVisits', 0)
        ->has('latestFeedback', 0)
        ->missing('feedbackByTeam'),
    );
});

test('dashboard shows no show count', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Appointment::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'status' => 'No Show', 'scheduled_at' => now()]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->where('summary.no_show', 1));
});

test('staff can view dashboard', function () {
    $staff = User::factory()->create()->assignRole(RoleName::STAFF);
    $this->actingAs($staff)->get(route('dashboard'))->assertOk();
});

test('registered visitor can view dashboard', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    Visitor::factory()->create(['user_id' => $rv->id]);
    $this->actingAs($rv)->get(route('dashboard'))->assertOk();
});

test('registered visitor with incomplete profile is redirected to complete profile', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    Visitor::factory()->create([
        'user_id' => $rv->id,
        'identification_type' => null,
        'identification_number' => null,
        'institution_name' => null,
        'gender' => null,
    ]);

    $this->actingAs($rv)->get(route('dashboard'))
        ->assertRedirect(route('profile.edit'));
});
