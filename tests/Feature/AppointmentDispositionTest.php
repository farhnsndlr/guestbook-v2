<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function dispositionStaff(string $name): array
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['name' => $name, 'user_id' => $user->id, 'is_active' => true]);

    return [$user, $staff];
}

function dispositionAppointment(Staff $staff, string $status = 'Pending'): Appointment
{
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);

    return Appointment::factory()->create([
        'visitor_id' => Visitor::factory(),
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'status' => $status,
        'scheduled_at' => now(),
    ]);
}

test('staff cannot dispose pending appointment or change pic independently', function () {
    Mail::fake();
    [$userA, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);

    $this->actingAs($userA)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffB->id,
        'disposition_note' => 'Mohon ditangani.',
    ])->assertForbidden();

    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staffA->id)
        ->and($appointment->status)->toBe('Pending')
        ->and($appointment->original_staff_id)->toBeNull()
        ->and($appointment->logs()->count())->toBe(0)
        ->and($appointment->assignmentHistories()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('non-owner staff visitor and staff-less user cannot dispose appointment', function () {
    [$owner, $staffA] = dispositionStaff('Pegawai A');
    [$other, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);
    $visitor = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $staffless = User::factory()->create()->assignRole(RoleName::STAFF->value);

    $this->actingAs($other)->post(route('appointments.dispose', $appointment), ['target_staff_id' => $staffB->id])->assertForbidden();
    $this->actingAs($visitor)->post(route('appointments.dispose', $appointment), ['target_staff_id' => $staffB->id])->assertForbidden();
    $this->actingAs($staffless)->post(route('appointments.dispose', $appointment), ['target_staff_id' => $staffB->id])->assertForbidden();
    expect($appointment->fresh()->staff_id)->toBe($staffA->id);
});

test('direct service dispose call throws authorization exception', function () {
    [$userA, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);

    expect(fn () => app(AppointmentWorkflowService::class)->dispose($appointment, $staffB, 'Direct', $userA))
        ->toThrow(AuthorizationException::class, 'Gunakan jalur assignment resmi untuk mengubah PIC.');
});

test('disposition controls are hidden from staff and cannot be accessed via ui', function () {
    config(['inertia.ssr.enabled' => false]);
    [$owner, $staffA] = dispositionStaff('Pegawai A');
    $appointment = dispositionAppointment($staffA);

    $this->actingAs($owner)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->where('transitions.can_dispose', false)
        ->has('disposition_staff', 0));
});

test('official assignment remains functional with ownership isolation and complete audit trail', function (string $role) {
    Mail::fake();
    $fo = User::factory()->create()->assignRole($role);
    [$userA, $staffA] = dispositionStaff('Pegawai A');
    [$userB, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);

    $team = $appointment->team;
    app(TeamManagementService::class)->addMember($team, $staffB);
    app(StaffAssignmentService::class)->assign($staffB, $appointment->service_id);

    $response = $this->actingAs($fo)->put(route('appointments.assignment.update', $appointment), [
        'staff_id' => $staffB->id,
        'reason' => 'Pergantian jadwal oleh FO',
    ]);

    $response->assertSessionHasNoErrors();
    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staffB->id)
        ->and($appointment->team_id)->toBe($team->id);

    $history = $appointment->assignmentHistories()->latest('id')->first();
    expect($history->previous_staff_id)->toBe($staffA->id)
        ->and($history->new_staff_id)->toBe($staffB->id)
        ->and($history->action)->toBe('reassigned')
        ->and($history->reason)->toBe('Pergantian jadwal oleh FO')
        ->and($history->assigned_by)->toBe($fo->id)
        ->and($appointment->status)->toBe('Pending')
        ->and($appointment->original_staff_id)->toBeNull();
    config(['inertia.ssr.enabled' => false]);
    $this->actingAs($userA)->get(route('appointments.show', $appointment))->assertForbidden();
    $this->actingAs($userB)->get(route('appointments.show', $appointment))->assertOk();
    [$unrelated] = dispositionStaff('Pegawai C');
    $this->actingAs($unrelated)->get(route('appointments.show', $appointment))->assertForbidden();
    $this->actingAs($userA)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_appointments', 0)->has('latestAppointments', 0));
    $this->actingAs($userB)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_appointments', 1)->where('latestAppointments.0.id', $appointment->id));
})->with([RoleName::FRONT_OFFICE->value, RoleName::ADMINISTRATOR->value]);

test('visitor pages never expose internal audit or staff assignment details', function () {
    config(['inertia.ssr.enabled' => false]);
    [$staffUser, $staffA] = dispositionStaff('Pegawai A');
    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $visitorUser->id]);
    $otherVisitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $otherVisitorUser->id]);

    $appointment = dispositionAppointment($staffA);
    $appointment->update(['visitor_id' => $visitor->id]);

    $this->actingAs($visitorUser)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->missing('appointment.staff')
        ->missing('appointment.staff_id')
        ->missing('appointment.original_staff_id')
        ->missing('appointment.original_staff')
        ->missing('appointment.logs'));

    $this->actingAs($visitorUser)->get(route('appointments.index'))
        ->assertRedirect(route('history.index', ['type' => 'appointment']));

    $this->actingAs($otherVisitorUser)->get(route('appointments.show', $appointment))->assertForbidden();
});

test('administrator cannot bypass disposition guard to change pic outside official assignment', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    [, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);

    $this->actingAs($admin)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffB->id,
    ])->assertForbidden();
});

test('closed disposition rejects invalid targets without changing ownership or audit', function (string $target) {
    [$owner, $staff] = dispositionStaff('Pegawai A');
    [, $other] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staff);
    if ($target === 'inactive') {
        $other->update(['is_active' => false]);
    }
    if ($target === 'owner unmapped') {
        $staff->services()->detach($appointment->service_id);
    }
    $targetId = match ($target) {
        'self' => $staff->id,
        'unknown' => (string) Str::uuid(),
        default => $other->id,
    };
    $before = $appointment->fresh()->getAttributes();
    $this->actingAs($owner)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $targetId, 'status' => 'Completed',
        'original_staff_id' => $other->id, 'disposed_by' => 'forged',
    ])->assertForbidden();
    expect($appointment->fresh()->getAttributes())->toBe($before)
        ->and($appointment->logs()->count())->toBe(0)
        ->and($appointment->assignmentHistories()->count())->toBe(0);
})->with(['self', 'inactive', 'unknown', 'outside service', 'owner unmapped']);

test('appointment lifecycle cannot be manipulated through closed disposition route', function (string $status) {
    [$userA, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA, $status);
    $before = $appointment->fresh()->getAttributes();

    $this->actingAs($userA)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffB->id,
    ])->assertForbidden();

    expect($appointment->fresh()->getAttributes())->toBe($before);
})->with(['Pending', 'Approved', 'In Progress', 'Completed', 'Cancelled', 'Rejected', 'No Show']);
