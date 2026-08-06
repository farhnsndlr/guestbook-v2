<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function workflowSetup(): array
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

    return [$appointment, $staff];
}

test('staff can approve a pending appointment', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();

    $response = $this->actingAs($staff)->post(route('appointments.approve', $appointment));

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('Approved');
    expect($appointment->fresh()->logs)->toHaveCount(1);
    expect($appointment->fresh()->logs->first()->new_status)->toBe('Approved');
});

test('administrator can approve a pending appointment', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$appointment] = workflowSetup();

    $response = $this->actingAs($admin)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    expect($appointment->fresh()->status)->toBe('Approved');
});

test('staff can reject a pending appointment with reason', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();

    $response = $this->actingAs($staff)->post(route('appointments.reject', $appointment), [
        'reason' => 'Jadwal tidak sesuai',
    ]);

    $response->assertRedirect();
    $appointment->refresh();
    expect($appointment->status)->toBe('Rejected');
    expect($appointment->rejection_reason)->toBe('Jadwal tidak sesuai');
    expect($appointment->logs)->toHaveCount(1);
});

test('rejection without reason is blocked', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();

    $response = $this->actingAs($staff)->post(route('appointments.reject', $appointment), ['reason' => '']);
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('staff can cancel a pending appointment', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();

    $response = $this->actingAs($staff)->post(route('appointments.cancel', $appointment));

    $response->assertRedirect();
    expect($appointment->fresh()->status)->toBe('Cancelled');
    expect($appointment->fresh()->logs)->toHaveCount(1);
});

test('staff can reschedule and appointment returns to pending', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();

    $newDate = now()->addDays(10)->format('Y-m-d\TH:i');

    $response = $this->actingAs($staff)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newDate,
    ]);

    $response->assertRedirect();
    $appointment->refresh();
    expect($appointment->status)->toBe('Pending');
    expect($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($newDate);
    // 2 logs: Rescheduled + back to Pending
    expect($appointment->logs)->toHaveCount(2);
});

test('staff can mark no show on approved appointment', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();
    $appointment->update(['status' => 'Approved']);

    $response = $this->actingAs($staff)->post(route('appointments.no-show', $appointment));

    $response->assertRedirect();
    expect($appointment->fresh()->status)->toBe('No Show');
    expect($appointment->fresh()->logs)->toHaveCount(1);
});

test('no show only valid from approved', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup(); // status: Pending

    $response = $this->actingAs($staff)->post(route('appointments.no-show', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot approve an already approved appointment', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();
    $appointment->update(['status' => 'Approved']);

    $response = $this->actingAs($staff)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot approve a rejected appointment', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();
    $appointment->update(['status' => 'Rejected']);

    $response = $this->actingAs($staff)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('log records include actor information', function () {
    $staff = User::factory()->create(['name' => 'Staff Approver']);
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = workflowSetup();

    $this->actingAs($staff)->post(route('appointments.approve', $appointment));

    $log = $appointment->fresh()->logs->first();
    expect((int) $log->actor_id)->toBe($staff->id);
    expect($log->actor_type)->toBe(User::class);
});

test('front office cannot execute workflow actions', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$appointment] = workflowSetup();

    $this->actingAs($fo)->post(route('appointments.approve', $appointment))
        ->assertForbidden();
});

test('registered visitor cannot execute workflow actions', function () {
    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$appointment] = workflowSetup();

    $this->actingAs($visitorUser)->post(route('appointments.approve', $appointment))
        ->assertForbidden();
});
