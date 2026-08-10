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
    app(RbacService::class)->syncRolesAndPermissions();
});

/**
 * Build a Staff-role user linked to the given Staff profile.
 */
function isolationStaffUser(Staff $profile): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $profile->update(['user_id' => $user->id]);

    return $user;
}

function isolationSetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);

    $staffA = Staff::factory()->create(['is_active' => true]);
    $staffB = Staff::factory()->create(['is_active' => true]);
    $staffA->services()->attach($service->id);
    $staffB->services()->attach($service->id);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $visitB = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    return [$staffA, $staffB, $appointmentB, $visitB];
}

test('staff a cannot view staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->get(route('appointments.show', $appointmentB))->assertForbidden();
});

test('staff a cannot update staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->put(route('appointments.update', $appointmentB), [
        'staff_id' => $appointmentB->staff_id,
        'service_id' => $appointmentB->service_id,
        'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
    ])->assertForbidden();
});

test('staff a cannot delete staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->delete(route('appointments.destroy', $appointmentB))->assertForbidden();
});

test('staff a cannot run any workflow on staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $workflowActions = ['approve', 'reject', 'reschedule', 'cancel', 'no-show'];

    foreach ($workflowActions as $action) {
        $payload = match ($action) {
            'reject' => ['reason' => 'tidak sesuai'],
            'reschedule' => ['scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i')],
            default => [],
        };

        $this->actingAs($userA)
            ->post(route("appointments.{$action}", $appointmentB), $payload)
            ->assertForbidden();

        expect($appointmentB->fresh()->status)->toBe('Pending');
    }
});

test('staff a cannot access staff b visit', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->get(route('visits.show', $visitB))->assertForbidden();
});

test('staff a cannot update staff b visit', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->put(route('visits.update', $visitB), [
        'staff_id' => $visitB->staff_id,
        'service_id' => $visitB->service_id,
    ])->assertForbidden();
});

test('staff a cannot run any workflow on staff b visit', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $workflowActions = ['verify', 'check-in', 'waiting', 'start-service', 'complete'];

    foreach ($workflowActions as $action) {
        $this->actingAs($userA)
            ->post(route("visits.{$action}", $visitB))
            ->assertForbidden();

        expect($visitB->fresh()->visit_status)->toBe('Created');
    }
});

test('staff sees only own appointments in the list', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $appointmentA = Appointment::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($userA)->get(route('appointments.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('appointments/index')
        ->has('appointments.data', 1)
        ->where('appointments.data.0.id', $appointmentA->id));
    $this->assertNotContains($appointmentB->id, $response->viewData('page')['props']['appointments']['data'] ?? []);
});

test('appointment index query parameters cannot bypass staff ownership', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $appointmentA = Appointment::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'status' => 'Pending',
        'purpose' => 'UNIQUE_OWN',
    ]);
    $appointmentB->update(['purpose' => 'UNIQUE_OTHER']);

    $bypasses = [
        ['staff_id' => $appointmentB->staff_id],
        ['search' => 'UNIQUE_OTHER'],
        ['status' => 'Pending'],
        ['page' => 2],
    ];

    foreach ($bypasses as $params) {
        $response = $this->actingAs($userA)->get(route('appointments.index', $params));
        $response->assertOk();
        $this->assertNotContains($appointmentB->id, $response->viewData('page')['props']['appointments']['data'] ?? []);
    }

    // Own search still resolves within scope.
    $own = $this->actingAs($userA)->get(route('appointments.index', ['search' => 'UNIQUE_OWN']));
    $own->assertInertia(fn ($page) => $page->has('appointments.data', 1)->where('appointments.data.0.id', $appointmentA->id));
});

test('unlinked staff gets empty appointment and visit indexes', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, , $appointmentB, $visitB] = isolationSetup();

    $appointments = $this->actingAs($user)->get(route('appointments.index'));
    $appointments->assertOk();
    $appointments->assertInertia(fn ($page) => $page->has('appointments.data', 0));

    $visits = $this->actingAs($user)->get(route('visits.index'));
    $visits->assertOk();
    $visits->assertInertia(fn ($page) => $page->has('visits.data', 0));

    $this->assertNotContains($appointmentB->id, $appointments->viewData('page')['props']['appointments']['data'] ?? []);
    $this->assertNotContains($visitB->id, $visits->viewData('page')['props']['visits']['data'] ?? []);
});

test('staff can view and mutate own appointment', function () {
    [$staffA, , , ] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $appointmentA = Appointment::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'status' => 'Pending',
    ]);

    $this->actingAs($userA)->get(route('appointments.show', $appointmentA))->assertOk();
    $this->actingAs($userA)
        ->post(route('appointments.approve', $appointmentA))
        ->assertSessionHas('success');
    expect($appointmentA->fresh()->status)->toBe('Approved');
});

test('staff sees only own visits in the list', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $response = $this->actingAs($userA)->get(route('visits.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('visits/index')
        ->has('visits.data', 1)
        ->where('visits.data.0.id', $visitA->id));
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
});

test('staff cannot find staff b visit through search', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'notes' => 'UNIQUE_A',
    ]);
    $visitB->update(['notes' => 'UNIQUE_B']);

    $response = $this->actingAs($userA)->get(route('visits.index', ['search' => 'UNIQUE_B']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('visits/index')
        ->has('visits.data', 0));
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);

    $responseOwn = $this->actingAs($userA)->get(route('visits.index', ['search' => 'UNIQUE_A']));
    $responseOwn->assertInertia(fn ($page) => $page
        ->has('visits.data', 1)
        ->where('visits.data.0.id', $visitA->id));
});

test('staff_id query cannot bypass staff ownership', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $response = $this->actingAs($userA)->get(route('visits.index', ['staff_id' => $staffA->id]));

    $response->assertOk();
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);

    // A staff A user trying to view staff B's visits must still only see their own.
    $responseB = $this->actingAs($userA)->get(route('visits.index', ['staff_id' => $visitB->staff_id]));
    $responseB->assertOk();
    $this->assertNotContains($visitB->id, $responseB->viewData('page')['props']['visits']['data'] ?? []);
});

test('status and source filtering cannot bypass staff ownership', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    // staff B visit is Created + Walk-in. Filter to that exact combo; staff A must get nothing.
    $response = $this->actingAs($userA)->get(route('visits.index', [
        'visit_status' => 'Created',
        'visit_source' => 'Walk-in',
    ]));

    $response->assertOk();
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
});

test('sorting cannot bypass staff ownership', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $response = $this->actingAs($userA)->get(route('visits.index', ['sort_by' => 'created_at', 'sort_direction' => 'asc']));

    $response->assertOk();
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
});

test('pagination cannot expose staff b visits', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    // Create 12 own visits so pagination actually spills onto page 2.
    Visit::factory()->count(12)->create([
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    foreach ([1, 2, 3] as $page) {
        $response = $this->actingAs($userA)->get(route('visits.index', ['page' => $page]));
        $response->assertOk();
        $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
    }

    $page2 = $this->actingAs($userA)->get(route('visits.index', ['page' => 2]));
    $page2->assertInertia(fn ($page) => $page->has('visits.data', 2));
});

test('staff without linked profile gets an empty visit list', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, , , $visitB] = isolationSetup();

    $response = $this->actingAs($user)->get(route('visits.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('visits/index')
        ->has('visits.data', 0));
});

test('front office retains global visit list', function () {
    [, , , $visitB] = isolationSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($user)->get(route('visits.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('visits.data', 1));
});

test('management retains global visit list', function () {
    [, , , $visitB] = isolationSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::MANAGEMENT->value);

    $this->actingAs($user)->get(route('visits.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('visits.data', 1));
});

test('staff can view and mutate own visit', function () {
    [$staffA, , , ] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($userA)->get(route('visits.show', $visitA))->assertOk();
    $this->actingAs($userA)
        ->post(route('visits.verify', $visitA))
        ->assertSessionHas('success');
    expect($visitA->fresh()->visit_status)->toBe('Verified');
});

test('staff user without linked profile cannot access any appointment or visit', function () {
    [, , $appointmentB, $visitB] = isolationSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $this->actingAs($user)->get(route('appointments.show', $appointmentB))->assertForbidden();
    $this->actingAs($user)->get(route('visits.show', $visitB))->assertForbidden();
});

test('administrator retains global appointment and visit access', function () {
    [, , $appointmentB, $visitB] = isolationSetup();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get(route('appointments.show', $appointmentB))->assertOk();
    $this->actingAs($admin)->get(route('visits.show', $visitB))->assertOk();
    $this->actingAs($admin)->post(route('appointments.approve', $appointmentB))->assertSessionHas('success');
});

test('staff cannot delete any visit, including own', function () {
    [$staffA, , , ] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($userA)->delete(route('visits.destroy', $visitA))->assertForbidden();
    $this->assertDatabaseHas('visits', ['id' => $visitA->id]);
});

test('index can props match the capability contract per role', function () {
    [$staffA, , , ] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    // Staff: create=false, update=true (service owner), delete=false.
    $this->actingAs($userA)->get(route('visits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', false)
            ->where('can.update', true)
            ->where('can.delete', false));

    // Administrator: all.
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $this->actingAs($admin)->get(route('visits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', true)
            ->where('can.update', true)
            ->where('can.delete', true));

    // Management: read-only, no mutating props.
    $mgmt = User::factory()->create();
    $mgmt->assignRole(RoleName::MANAGEMENT->value);
    $this->actingAs($mgmt)->get(route('visits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', false)
            ->where('can.update', false)
            ->where('can.delete', false));
});

test('staff update of own visit requires manage permission', function () {
    [$staffA, , , ] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($userA)->put(route('visits.update', $visitA), [
        'staff_id' => $visitA->staff_id,
        'service_id' => $visitA->service_id,
    ])->assertSessionHas('success');
    $this->actingAs($userA)->put(route('visits.update', $visitA), [
        'staff_id' => $visitA->staff_id,
        'service_id' => $visitA->service_id,
        'notes' => 'diubah',
    ])->assertSessionHas('success');
});

test('management cannot mutate visits via any action', function () {
    [, , , $visitB] = isolationSetup();
    $mgmt = User::factory()->create();
    $mgmt->assignRole(RoleName::MANAGEMENT->value);

    $this->actingAs($mgmt)->put(route('visits.update', $visitB), [
        'staff_id' => $visitB->staff_id,
        'service_id' => $visitB->service_id,
    ])->assertForbidden();
    $this->actingAs($mgmt)->delete(route('visits.destroy', $visitB))->assertForbidden();
    foreach (['verify', 'check-in', 'waiting', 'start-service', 'complete'] as $action) {
        $this->actingAs($mgmt)->post(route("visits.{$action}", $visitB))->assertForbidden();
    }
});
