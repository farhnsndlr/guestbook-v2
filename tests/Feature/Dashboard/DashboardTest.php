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
use Carbon\Carbon;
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
        'queue_date' => today('Asia/Jakarta'),
        'queue_type' => 'walk_in',
        'queue_number' => $label === 'A' ? 1 : 2,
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

function dashCreateTeamFeedback(Position $position, int $count, int $rating = 5): void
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

        Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => $rating]);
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

test('completed statistics use operational date instead of completion date', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();

    Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'queue_date' => '2026-09-27',
        'arrived_at' => '2026-09-27 03:00:00',
        'completed_at' => '2026-09-28 03:00:00',
    ]);
    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => AppointmentStatus::COMPLETED->value,
        'scheduled_at' => '2026-09-27 03:00:00',
        'completed_at' => '2026-09-28 03:00:00',
    ]);

    $this->actingAs($admin)->get(route('dashboard', ['date' => '2026-09-28']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_visits', 0)
            ->where('summary.total_appointments', 0)
            ->where('summary.completed', 0)
            ->where('summary.waiting', 0));

    $this->get(route('dashboard', ['date' => '2026-09-27']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_visits', 1)
            ->where('summary.total_appointments', 1)
            ->where('summary.completed', 2));
});

test('dashboard shows latest appointments', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Appointment::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'scheduled_at' => now()]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->has('latestAppointments', 1));
});

test('dashboard shows latest visits', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'queue_date' => today('Asia/Jakarta'), 'queue_type' => 'walk_in', 'queue_number' => 1]);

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
        'scheduled_at' => now(),
        'created_at' => now(),
    ]);
    $completedVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'arrived_at' => now(),
        'created_at' => now(),
        'completed_at' => now(),
        'queue_date' => today('Asia/Jakarta'),
        'queue_type' => 'walk_in',
        'queue_number' => 1,
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_visits', 1)
            ->where('summary.total_appointments', 1)
            ->where('summary.waiting', 1)
            ->where('summary.completed', 1)
            ->where('summary.rejected', 0)
            ->where('latestAppointments.0.id', $appointment->id)
            ->where('latestVisits.0.id', $completedVisit->id),
        );

    Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => VisitStatus::WAITING->value,
        'arrived_at' => now()->subWeeks(2),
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
            ->where('summary.total_visits', 1)
            ->where('summary.total_appointments', 1)
            ->where('summary.waiting', 1)
            ->where('summary.completed', 1)
            ->where('summary.rejected', 0)
            ->has('latestAppointments', 1)
            ->has('latestVisits', 1),
        );
});

test('selected date synchronizes completed activity across dashboard queue and lists', function () {
    Carbon::setTestNow(Carbon::parse('2026-09-20 03:00:00', 'UTC'));
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => AppointmentStatus::COMPLETED->value,
        'scheduled_at' => '2026-09-15 03:00:00',
        'started_at' => '2026-09-15 03:05:00',
        'completed_at' => '2026-09-15 04:00:00',
    ]);
    $visit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'queue_date' => '2026-09-15',
        'queue_type' => 'walk_in',
        'queue_number' => 1,
        'arrived_at' => '2026-09-15 02:00:00',
        'started_at' => '2026-09-15 02:10:00',
        'completed_at' => '2026-09-15 02:45:00',
    ]);

    $this->actingAs($admin)->get(route('dashboard', ['date' => '2026-09-15']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-15')
            ->where('summary.total_visits', 1)
            ->where('summary.total_appointments', 1)
            ->where('summary.completed', 2)
            ->where('summary.waiting', 0)
            ->where('queue.total', 2)
            ->where('queue.items.0.id', $visit->id)
            ->where('queue.items.1.id', $appointment->id)
            ->where('latestVisits.0.id', $visit->id)
            ->where('latestAppointments.0.id', $appointment->id));

    $this->get(route('queues.index', ['date' => '2026-09-15']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 2)
            ->where('summary.completed', 2)
            ->where('queues.total', 2));

    $this->get(route('history.index', [
        'period' => 'custom',
        'start_date' => '2026-09-15',
        'end_date' => '2026-09-15',
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', 2)
        ->where('summary.visits', 1)
        ->where('summary.appointments', 1)
        ->where('history.total', 2));

    $this->get(route('dashboard', ['date' => '2026-09-16']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-16')
            ->where('summary.total_visits', 0)
            ->where('summary.total_appointments', 0)
            ->where('summary.completed', 0)
            ->where('queue.total', 0)
            ->has('latestVisits', 0)
            ->has('latestAppointments', 0));

    $this->get(route('dashboard', ['date' => '2026-09-20']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-20')
            ->where('summary.total_visits', 0)
            ->where('summary.total_appointments', 0)
            ->where('queue.total', 0));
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
            ->where('summary.rejected', 0)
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

test('administrator dashboard excludes service quality analytics', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);

    $posLow = Position::factory()->create(['name' => 'Tim Pelayanan Kurang']);
    $posHigh = Position::factory()->create(['name' => 'Tim Pelayanan Unggul']);

    // Tim Pelayanan Kurang has average rating 2.0 (ratings: 1, 3)
    dashCreateTeamFeedback($posLow, 1, rating: 1);
    dashCreateTeamFeedback($posLow, 1, rating: 3);

    // Tim Pelayanan Unggul has average rating 5.0 (ratings: 5, 5, 5)
    dashCreateTeamFeedback($posHigh, 3, rating: 5);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('feedbackByTeam'),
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
    Feedback::factory()->create(['visit_id' => $validVisit->id, 'rating' => 4]);

    $deletedFeedbackVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);
    Feedback::factory()->create(['visit_id' => $deletedFeedbackVisit->id, 'rating' => 1])->delete();

    $deletedVisit = Visit::factory()->completed()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);
    Feedback::factory()->create(['visit_id' => $deletedVisit->id, 'rating' => 2]);
    $deletedVisit->delete();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('feedbackByTeam'),
        );
});

test('administrator receives an empty feedback aggregation when no feedback exists', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->missing('feedbackByTeam'));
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
        ->where('layout_variant', 'admin')
        ->where('summary.total_visits', 2)
        ->where('summary.total_appointments', 2)
        ->where('summary.walk_in_today', 2)
        ->where('summary.waiting', 2)
        ->where('summary.rejected', 0)
        ->where('summary.no_show', 2)
        ->has('latestAppointments', 2)
        ->has('latestVisits', 2)
        ->has('latestFeedback', 2)
        ->missing('feedbackByTeam'),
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
        ->where('layout_variant', 'front_office')
        ->where('summary.total_visits', 2)
        ->where('summary.total_appointments', 2)
        ->where('summary.rejected', 0)
        ->has('latestAppointments', 2)
        ->has('latestVisits', 2)
        ->has('latestFeedback', 0)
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
        ->where('layout_variant', 'staff')
        ->where('summary.total_visits', 1)
        ->where('summary.total_appointments', 1)
        ->where('summary.walk_in_today', 1)
        ->where('summary.waiting', 1)
        ->where('summary.rejected', 0)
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
        ->where('summary.rejected', 0)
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

test('dashboard shows rejected appointment count correctly', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Rejected',
        'scheduled_at' => now(),
        'rejection_reason' => 'Staff tidak ada di tempat.',
    ]);
    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Rejected',
        'scheduled_at' => now(),
        'rejection_reason' => 'Jadwal bentrok.',
    ]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('summary.rejected', 2)
        ->where('summary.total_appointments', 2),
    );
});

test('operational status counts accurately reflect walk-in, in-service, and no-show database records across dates', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();

    // Walk-in created in the past
    Visit::factory()->walkIn()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => 'Waiting',
        'arrived_at' => now(),
        'created_at' => now()->subDays(5),
    ]);

    // In service visit
    Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Appointment',
        'visit_status' => 'In Service',
        'arrived_at' => now(),
        'created_at' => now()->subDays(2),
    ]);

    // No Show appointment scheduled in the past
    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'No Show',
        'scheduled_at' => now(),
    ]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('summary.walk_in', 1)
        ->where('summary.in_service', 1)
        ->where('summary.no_show', 1),
    );
});

test('staff role dashboard is strictly scoped to assigned records while administrator receives universal metrics', function () {
    [$userA, $staffA] = dashCreateStaffUser('Staff Alpha');
    [$userB, $staffB] = dashCreateStaffUser('Staff Beta');
    $service = Service::factory()->create();
    $visitor = Visitor::factory()->create();

    // Staff A data: 1 rejected, 1 in-service visit, 1 walk-in
    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffA->id,
        'service_id' => $service->id,
        'status' => 'Rejected',
        'scheduled_at' => now(),
    ]);
    Visit::factory()->walkIn()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffA->id,
        'service_id' => $service->id,
        'visit_status' => 'In Service',
        'arrived_at' => now(),
    ]);

    // Staff B data: 2 rejected, 1 in-service visit, 2 walk-in
    Appointment::factory()->count(2)->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'status' => 'Rejected',
        'scheduled_at' => now(),
    ]);
    Visit::factory()->walkIn()->count(2)->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'visit_status' => 'In Service',
        'arrived_at' => now(),
    ]);

    // Staff A should see only Staff A data
    $this->actingAs($userA)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.rejected', 1)
            ->where('summary.in_service', 1)
            ->where('summary.walk_in', 1)
            ->where('summary.total_appointments', 1)
            ->where('summary.total_visits', 1),
        );

    // Staff B should see only Staff B data
    $this->actingAs($userB)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.rejected', 2)
            ->where('summary.in_service', 2)
            ->where('summary.walk_in', 2)
            ->where('summary.total_appointments', 2)
            ->where('summary.total_visits', 2),
        );

    // Administrator should see universal total (3 rejected, 3 in_service, 3 walk_in)
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.rejected', 3)
            ->where('summary.in_service', 3)
            ->where('summary.walk_in', 3)
            ->where('summary.total_appointments', 3)
            ->where('summary.total_visits', 3),
        );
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

test('staff dashboard latestAppointments exposes lifecycle capabilities respecting scheduled time', function () {
    [$user, $staff] = dashCreateStaffUser('Dr. Staff');
    $service = Service::factory()->create();
    $visitor = Visitor::factory()->create(['name' => 'Farhan Sultan Nadir']);
    $staff->services()->attach($service->id);

    // Appointment 1: Approved, scheduled for past time (can_start: true)
    $readyAppt = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->subMinutes(15),
    ]);

    // Appointment 2: Approved, scheduled for tomorrow (can_start: false)
    $futureAppt = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addDay(),
    ]);

    // Appointment 3: In Progress (can_complete: true)
    $inProgressAppt = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'In Progress',
        'scheduled_at' => now()->subHours(1),
        'started_at' => now()->subMinutes(20),
    ]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->missing('activeAppointments')
        ->has('latestAppointments', 2)
        ->where('latestAppointments', function ($appointments) use ($readyAppt, $futureAppt, $inProgressAppt) {
            $ready = collect($appointments)->firstWhere('id', $readyAppt->id);
            $future = collect($appointments)->firstWhere('id', $futureAppt->id);
            $inProg = collect($appointments)->firstWhere('id', $inProgressAppt->id);

            return $ready['capabilities']['can_start'] === true
                && $future === null
                && $inProg['capabilities']['can_complete'] === true;
        }),
    );
});

test('visitor dashboard shows completed appointments without feedback for feedback submission', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    $completedAppt = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Completed',
        'completed_at' => now()->subMinutes(10),
    ]);

    $response = $this->actingAs($rv)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/visitor')
        ->has('completedAppointmentsWithoutFeedback', 1)
        ->where('completedAppointmentsWithoutFeedback.0.id', $completedAppt->id),
    );
});
