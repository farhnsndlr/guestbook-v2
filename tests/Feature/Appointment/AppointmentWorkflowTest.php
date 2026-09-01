<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Carbon\Carbon;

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

/** Create a Staff-role user linked to the given Staff profile. */
function staffUser(Staff $profile): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $profile->update(['user_id' => $user->id]);

    return $user;
}

test('staff can approve a pending appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment));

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
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reject', $appointment), [
        'reason' => 'Jadwal tidak sesuai',
    ]);

    $response->assertRedirect();
    $appointment->refresh();
    expect($appointment->status)->toBe('Rejected');
    expect($appointment->rejection_reason)->toBe('Jadwal tidak sesuai');
    expect($appointment->logs)->toHaveCount(1);
});

test('rejection without reason is blocked', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reject', $appointment), ['reason' => '']);
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('staff cannot cancel a pending appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.cancel', $appointment));

    $response->assertForbidden();
    expect($appointment->fresh()->status)->toBe('Pending');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('staff can reschedule and appointment returns to pending', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $newDate = now()->next(Carbon::WEDNESDAY)->addWeek()->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newDate,
    ]);

    $response->assertRedirect();
    $appointment->refresh();
    expect($appointment->status)->toBe('Pending');
    expect($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($newDate);
    // 2 logs: Rescheduled + back to Pending
    expect($appointment->logs)->toHaveCount(2);
});

test('staff cannot mark no show on approved appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'Approved']);

    $response = $this->actingAs($user)->post(route('appointments.no-show', $appointment));

    $response->assertForbidden();
    expect($appointment->fresh()->status)->toBe('Approved');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('no show only valid from approved', function () {
    [$appointment] = workflowSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($user)->post(route('appointments.no-show', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot approve an already approved appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'Approved']);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot approve a rejected appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'Rejected']);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('log records include actor information', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $this->actingAs($user)->post(route('appointments.approve', $appointment));

    $log = $appointment->fresh()->logs->first();
    expect((int) $log->actor_id)->toBe($user->id);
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

test('staff cannot reschedule to a past datetime', function () {
    $this->travelTo(now()->startOfMinute());

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => now()->subMinute()->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
    expect($appointment->fresh()->status)->toBe('Pending');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('staff cannot reschedule to exactly now', function () {
    $this->travelTo(now()->startOfMinute());

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => now()->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
    expect($appointment->fresh()->status)->toBe('Pending');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('staff can reschedule to a future datetime', function () {
    $this->travelTo(now()->startOfMinute());

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $newDate = now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newDate,
    ]);

    $response->assertSessionHas('success');
    $appointment->refresh();
    expect($appointment->status)->toBe('Pending');
    expect($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($newDate);
    expect($appointment->logs)->toHaveCount(2);
});

test('staff cannot reschedule appointment to Friday, Saturday, or Sunday', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $friday = now()->next(Carbon::FRIDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $friday,
    ]);

    $response->assertSessionHasErrors(['scheduled_at' => 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.']);
    expect($appointment->fresh()->status)->toBe('Pending');
});
