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
    app(RbacService::class)->syncRolesAndPermissions();
});

function capabilitySetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    return [$appointment, $staff, $visitor];
}

/** Build a Staff-role user linked to the given Staff profile. */
function capabilityStaffUser(Staff $profile): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $profile->update(['user_id' => $user->id]);

    return $user;
}

test('administrator receives all pending workflow capabilities', function () {
    [$appointment] = capabilitySetup();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $transitions = $response->viewData('page')['props']['transitions'] ?? [];
    expect($transitions['can_approve'])->toBeTrue();
    expect($transitions['can_reject'])->toBeTrue();
    expect($transitions['can_reschedule'])->toBeTrue();
    expect($transitions['can_cancel'])->toBeTrue();
    expect($transitions['can_no_show'])->toBeFalse();
});

test('administrator can run a pending workflow directly', function () {
    [$appointment] = capabilitySetup();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->post(route('appointments.approve', $appointment))->assertSessionHas('success');
});

test('management can view but receives no workflow capabilities', function () {
    [$appointment] = capabilitySetup();
    $mgmt = User::factory()->create();
    $mgmt->assignRole(RoleName::MANAGEMENT->value);

    $response = $this->actingAs($mgmt)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $transitions = $response->viewData('page')['props']['transitions'] ?? [];
    expect($transitions['can_approve'])->toBeFalse();
    expect($transitions['can_reject'])->toBeFalse();
    expect($transitions['can_reschedule'])->toBeFalse();
    expect($transitions['can_cancel'])->toBeFalse();
    expect($transitions['can_no_show'])->toBeFalse();
});

test('management workflow endpoint still returns 403', function () {
    [$appointment] = capabilitySetup();
    $mgmt = User::factory()->create();
    $mgmt->assignRole(RoleName::MANAGEMENT->value);

    $this->actingAs($mgmt)->post(route('appointments.approve', $appointment))->assertForbidden();
});

test('staff own appointment retains workflow capabilities', function () {
    [$appointment, $staff] = capabilitySetup();
    $user = capabilityStaffUser($staff);

    $response = $this->actingAs($user)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $transitions = $response->viewData('page')['props']['transitions'] ?? [];
    expect($transitions['can_approve'])->toBeTrue();
    expect($transitions['can_reject'])->toBeTrue();
    expect($transitions['can_reschedule'])->toBeTrue();
    expect($transitions['can_cancel'])->toBeTrue();
});

test('staff other appointment is denied and leaks no workflow capabilities', function () {
    $otherVisitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staffA = Staff::factory()->create(['is_active' => true]);
    $staffB = Staff::factory()->create(['is_active' => true]);
    $staffA->services()->attach($service->id);
    $staffB->services()->attach($service->id);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => $otherVisitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $userA = capabilityStaffUser($staffA);

    $this->actingAs($userA)->get(route('appointments.show', $appointmentB))->assertForbidden();
});

test('front office receives no appointment workflow capabilities', function () {
    [$appointment] = capabilitySetup();
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($fo)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $transitions = $response->viewData('page')['props']['transitions'] ?? [];
    expect($transitions['can_approve'])->toBeFalse();
    expect($transitions['can_reject'])->toBeFalse();
    expect($transitions['can_reschedule'])->toBeFalse();
    expect($transitions['can_cancel'])->toBeFalse();
    expect($transitions['can_no_show'])->toBeFalse();
});

test('appointment index exposes correct update/delete capability per role', function () {
    [$appointment] = capabilitySetup();

    // Administrator: full.
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $this->actingAs($admin)->get(route('appointments.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', true)
            ->where('can.update', true)
            ->where('can.delete', true));

    // Staff with own appointment: update/delete on own resource.
    [$appointmentB, $staffB] = capabilitySetup();
    $userB = capabilityStaffUser($staffB);
    $this->actingAs($userB)->get(route('appointments.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', false)
            ->where('can.update', true)
            ->where('can.delete', true));

    // Front Office: must never derive update/delete from can.create.
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    $this->actingAs($fo)->get(route('appointments.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', true)
            ->where('can.update', false)
            ->where('can.delete', false));

    // Management: read-only.
    $mgmt = User::factory()->create();
    $mgmt->assignRole(RoleName::MANAGEMENT->value);
    $this->actingAs($mgmt)->get(route('appointments.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', false)
            ->where('can.update', false)
            ->where('can.delete', false));
});

test('front office workflow endpoint still returns 403', function () {
    [$appointment] = capabilitySetup();
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($fo)->post(route('appointments.approve', $appointment))->assertForbidden();
});

test('registered visitor owner can view own pending appointment and may cancel', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $response = $this->actingAs($rv)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $transitions = $response->viewData('page')['props']['transitions'] ?? [];
    // Owner of a pending appointment may cancel it; must never get review actions.
    expect($transitions['can_cancel'])->toBeTrue();
    expect($transitions['can_approve'])->toBeFalse();
    expect($transitions['can_reject'])->toBeFalse();
    expect($transitions['can_reschedule'])->toBeFalse();
});

test('registered visitor owner cannot receive review workflow capabilities on own approved appointment', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $appointment->update(['status' => 'Approved']);
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $response = $this->actingAs($rv)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $transitions = $response->viewData('page')['props']['transitions'] ?? [];
    // Owner may cancel their own appointment (policy: update = owner, no status gate).
    // Review/approve/reject/reschedule/no-show must never be exposed.
    expect($transitions['can_cancel'])->toBeTrue();
    expect($transitions['can_approve'])->toBeFalse();
    expect($transitions['can_reject'])->toBeFalse();
    expect($transitions['can_reschedule'])->toBeFalse();
    expect($transitions['can_no_show'])->toBeFalse();
});

test('registered visitor owner cannot approve own pending appointment directly', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->post(route('appointments.approve', $appointment))->assertForbidden();
});

test('registered visitor owner cannot reject own pending appointment directly', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->post(route('appointments.reject', $appointment), ['reason' => 'tidak sesuai'])->assertForbidden();
});

test('registered visitor owner cannot reschedule own pending appointment directly', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
    ])->assertForbidden();
});

test('registered visitor owner cannot mark no show on own approved appointment directly', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $appointment->update(['status' => 'Approved']);
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->post(route('appointments.no-show', $appointment))->assertForbidden();
});

test('registered visitor owner can still cancel own pending appointment', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->post(route('appointments.cancel', $appointment))
        ->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('Cancelled');
});

test('registered visitor owner can still cancel own approved appointment', function () {
    [$appointment, , $visitor] = capabilitySetup();
    $appointment->update(['status' => 'Approved']);
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->post(route('appointments.cancel', $appointment))
        ->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('Cancelled');
});

test('registered visitor cannot review another visitor appointment', function () {
    $owner = Visitor::factory()->create();
    $other = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    $appt = Appointment::factory()->create([
        'visitor_id' => $owner->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'status' => 'Pending',
    ]);

    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $other->update(['user_id' => $rv->id]);

    $this->actingAs($rv)->get(route('appointments.show', $appt))->assertForbidden();
    $this->actingAs($rv)->post(route('appointments.approve', $appt))->assertForbidden();
    $this->actingAs($rv)->post(route('appointments.cancel', $appt))->assertForbidden();
});
