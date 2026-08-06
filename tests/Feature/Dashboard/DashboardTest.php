<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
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
        ->where('summary.total_visits_today', 2)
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

test('dashboard shows latest feedback', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    $visit = Visit::factory()->completed()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->has('latestFeedback', 1));
});

test('dashboard shows no show count', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visitor, $staff, $service] = dashSetup();
    Appointment::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'status' => 'No Show', 'scheduled_at' => now()]);

    $response = $this->actingAs($admin)->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->where('summary.no_show', 1));
});

test('management can view dashboard', function () {
    $mgmt = User::factory()->create()->assignRole(RoleName::MANAGEMENT);
    $this->actingAs($mgmt)->get(route('dashboard'))->assertOk();
});

test('staff can view dashboard', function () {
    $staff = User::factory()->create()->assignRole(RoleName::STAFF);
    $this->actingAs($staff)->get(route('dashboard'))->assertOk();
});

test('registered visitor can view dashboard', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $this->actingAs($rv)->get(route('dashboard'))->assertOk();
});
