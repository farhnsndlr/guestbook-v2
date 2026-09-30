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

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function completionFixture(): array
{
    $staffUser = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id]);
    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $visitorUser->id]);
    $service = Service::factory()->create();
    $staff->services()->attach($service);
    $original = now()->addDay()->startOfHour();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'In Progress',
        'scheduled_at' => $original->copy()->addHour(),
        'original_scheduled_at' => $original,
    ]);

    return [$appointment, $staffUser, $staff, $visitorUser];
}

test('active owner staff completes and other staff is forbidden', function () {
    [$appointment, $owner] = completionFixture();
    $other = User::factory()->create()->assignRole(RoleName::STAFF->value);
    Staff::factory()->create(['user_id' => $other->id]);

    $this->actingAs($other)->post(route('appointments.complete', $appointment))->assertForbidden();
    $this->actingAs($owner)->post(route('appointments.complete', $appointment))->assertSessionHas('success');

    $log = $appointment->fresh()->logs->sole();
    expect($appointment->fresh()->status)->toBe('Completed')
        ->and($log->previous_status)->toBe('In Progress')
        ->and($log->new_status)->toBe('Completed')
        ->and($log->actor_id)->toBe($owner->id);
});

test('front office completes only an in progress appointment', function () {
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    [$appointment] = completionFixture();

    $this->actingAs($frontOffice)->post(route('appointments.complete', $appointment))->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('Completed');

    [$pending] = completionFixture();
    $pending->update(['status' => 'Pending']);
    $this->actingAs($frontOffice)->post(route('appointments.complete', $pending))->assertSessionHas('error');
    expect($pending->fresh()->status)->toBe('Pending')
        ->and($pending->logs)->toHaveCount(0);
});

test('registered visitors cannot complete appointments', function () {
    [$appointment, , , $owner] = completionFixture();
    $other = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $other->id]);

    $this->actingAs($other)->post(route('appointments.complete', $appointment))->assertForbidden();
    $this->actingAs($owner)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->where('transitions.can_complete', false)
        ->missing('appointment.logs'));
    $this->actingAs($owner)->post(route('appointments.complete', $appointment))->assertForbidden();

    expect($appointment->fresh()->status)->toBe('In Progress')
        ->and($appointment->fresh()->logs)->toHaveCount(0);
});

test('completion is single transition and preserves schedule and appointment queue visit', function () {
    [$appointment, , , $owner] = completionFixture();
    $visit = Visit::factory()->create([
        'appointment_id' => $appointment->id,
        'visitor_id' => $appointment->visitor_id,
        'staff_id' => $appointment->staff_id,
        'service_id' => $appointment->service_id,
        'visit_source' => 'Appointment',
        'visit_status' => 'In Service',
        'queue_type' => 'appointment',
        'queue_number' => 1,
        'queue_date' => now()->toDateString(),
    ]);
    $scheduledAt = $appointment->scheduled_at;
    $originalScheduledAt = $appointment->original_scheduled_at;

    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $this->actingAs($frontOffice)->post(route('appointments.complete', $appointment))->assertSessionHas('success');
    $this->actingAs($frontOffice)->post(route('appointments.complete', $appointment))->assertSessionHas('error');

    expect($appointment->fresh()->logs)->toHaveCount(1)
        ->and($appointment->fresh()->scheduled_at->equalTo($scheduledAt))->toBeTrue()
        ->and($appointment->fresh()->original_scheduled_at->equalTo($originalScheduledAt))->toBeTrue()
        ->and($appointment->fresh()->hasChangedSchedule())->toBeTrue()
        ->and($visit->fresh()->queue_type)->toBe('appointment')
        ->and($visit->fresh()->queue_number)->toBe(1)
        ->and($visit->fresh()->queue_date->toDateString())->toBe(now()->toDateString());
});
