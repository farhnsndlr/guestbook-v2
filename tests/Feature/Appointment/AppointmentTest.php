<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function createAppointmentData(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    return [$visitor, $staff, $service];
}

test('unauthenticated users cannot access appointments', function () {
    $response = $this->get(route('appointments.index'));
    $response->assertRedirect(route('login'));
});

test('front office can create appointment for any visitor', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    [$visitor, $staff, $service] = createAppointmentData();

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'purpose' => 'Konsultasi program',
    ]);

    $response->assertRedirect(route('appointments.index'));
    $response->assertSessionHas('success');

    expect(Appointment::where('visitor_id', $visitor->id)->exists())->toBeTrue();
    expect(Appointment::first()->status)->toBe('Pending');
});

test('registered visitor can create their own appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $response = $this->actingAs($user)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        'purpose' => 'Audiensi pimpinan',
    ]);

    $response->assertRedirect(route('appointments.index'));
    $response->assertSessionHas('success');
});

test('scheduled date must be in the future', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    [$visitor, $staff, $service] = createAppointmentData();

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->subDay()->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
});

test('staff must be active to receive appointment', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $staff->update(['is_active' => false]);

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect(Appointment::count())->toBe(0);
});

test('staff must provide the selected service', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $otherService = Service::factory()->create(['is_active' => true]);
    // staff not assigned to otherService

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $otherService->id,
        'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect(Appointment::count())->toBe(0);
});

test('administrator can view appointment list with filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();

    Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDay(), 'status' => 'Pending',
    ]);
    Appointment::factory()->approved()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDays(2),
    ]);

    $response = $this->actingAs($admin)->get(route('appointments.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('appointments/index')
        ->has('appointments.data', 2),
    );

    $filtered = $this->actingAs($admin)->get(route('appointments.index', ['status' => 'Pending']));
    $filtered->assertOk();
    $filtered->assertInertia(fn (Assert $page) => $page->has('appointments.data', 1));
});

test('administrator can update an appointment', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $newStaff = Staff::factory()->create(['is_active' => true]);
    $newStaff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
    ]);

    $response = $this->actingAs($admin)->put(route('appointments.update', $appointment), [
        'staff_id' => $newStaff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(7)->format('Y-m-d\TH:i'),
    ]);

    $response->assertRedirect(route('appointments.index'));
    $appointment->refresh();
    expect($appointment->staff_id)->toBe($newStaff->id);
});

test('administrator can soft delete an appointment', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
    ]);

    $response = $this->actingAs($admin)->delete(route('appointments.destroy', $appointment));
    $response->assertRedirect(route('appointments.index'));
    $this->assertSoftDeleted('appointments', ['id' => $appointment->id]);
});

test('management and staff roles cannot create appointments', function () {
    $roles = [RoleName::MANAGEMENT, RoleName::STAFF];
    [$visitor, $staff, $service] = createAppointmentData();

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user)->post(route('appointments.store'), [
            'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertForbidden();
    }
});
