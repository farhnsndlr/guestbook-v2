<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;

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
