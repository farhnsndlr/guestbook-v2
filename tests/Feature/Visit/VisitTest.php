<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function visitSetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    return [$visitor, $staff, $service];
}

test('unauthenticated cannot access visits', function () {
    $this->get(route('visits.index'))->assertRedirect(route('login'));
});

test('front office can create walk-in visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $response = $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'institution_name' => 'Universitas X',
    ]);

    $response->assertRedirect(route('visits.index'));
    $this->assertDatabaseHas('visits', [
        'visitor_id' => $visitor->id, 'visit_source' => 'Walk-in', 'visit_status' => 'Created',
    ]);
    expect(Visit::first()->logs)->toHaveCount(1);
    expect(Visit::first()->logs->first()->new_status)->toBe('Created');
});

test('front office can create appointment-based visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    $response = $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
    ]);

    $response->assertRedirect();
    $visit = Visit::first();
    expect($visit->appointment_id)->toBe($appointment->id);
    expect($visit->visit_source)->toBe('Appointment');
});

test('appointment must be approved to create visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
    ])->assertSessionHas('error');
});

test('appointment visitor must match visit visitor', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    $otherVisitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $otherVisitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
    ])->assertSessionHas('error');
});

test('appointment staff must match visit staff', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    $otherStaff = Staff::factory()->create(['is_active' => true]);
    $otherStaff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $otherStaff->id, 'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
    ])->assertSessionHas('error');
});

test('staff must provide selected service', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    $otherService = Service::factory()->create(['is_active' => true]);
    // staff not assigned to otherService

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $otherService->id,
        'visit_source' => 'Walk-in',
    ])->assertSessionHas('error');
});

test('administrator can view visit list with filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = visitSetup();

    Visit::factory()->walkIn()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);
    Visit::factory()->walkIn()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);

    $response = $this->actingAs($admin)->get(route('visits.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('visits/index')->has('visits.data', 2));
});

test('administrator can soft delete visit', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = visitSetup();

    $visit = Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);

    $this->actingAs($admin)->delete(route('visits.destroy', $visit))->assertRedirect();
    $this->assertSoftDeleted('visits', ['id' => $visit->id]);
});

test('management cannot create visits', function () {
    $mgmt = User::factory()->create();
    $mgmt->assignRole(RoleName::MANAGEMENT->value);
    [$visitor, $staff, $service] = visitSetup();

    $this->actingAs($mgmt)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ])->assertForbidden();
});
