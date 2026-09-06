<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\RbacService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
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
    $service = Service::factory()->create();
    $staff->services()->attach($service);

    return Appointment::factory()->create([
        'visitor_id' => Visitor::factory(),
        'service_id' => $service->id,
        'staff_id' => $staff->id,
        'status' => $status,
        'scheduled_at' => now(),
    ]);
}

function assignDispositionService(Staff $staff, Appointment $appointment): void
{
    $staff->services()->syncWithoutDetaching($appointment->service_id);
}

test('current staff can dispose pending appointment with complete audit trail', function () {
    Mail::fake();
    [$userA, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);
    assignDispositionService($staffB, $appointment);

    $this->actingAs($userA)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffB->id,
        'disposition_note' => 'Mohon ditangani.',
        'original_staff_id' => $staffB->id,
        'disposed_by' => 'palsu',
    ])->assertRedirect(route('appointments.index'))->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staffB->id)
        ->and($appointment->original_staff_id)->toBe($staffA->id)
        ->and($appointment->status)->toBe('Pending');

    $log = $appointment->logs()->first();
    expect($log->previous_staff_id)->toBe($staffA->id)
        ->and($log->new_staff_id)->toBe($staffB->id)
        ->and($log->actor_id)->toBe($userA->id)
        ->and($log->remarks)->toBe('Mohon ditangani.');

    $notification = DatabaseNotification::query()->where('notifiable_id', $staffB->user_id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('appointment.disposed')
        ->and(DatabaseNotification::query()->where('notifiable_id', $userA->id)->count())->toBe(0);
});

test('ownership moves strictly to recipient across detail and dashboard', function () {
    [$userA, $staffA] = dispositionStaff('Pegawai A');
    [$userB, $staffB] = dispositionStaff('Pegawai B');
    [$userC] = dispositionStaff('Pegawai C');
    $appointment = dispositionAppointment($staffA);
    assignDispositionService($staffB, $appointment);

    $this->actingAs($userA)->post(route('appointments.dispose', $appointment), ['target_staff_id' => $staffB->id]);

    $this->actingAs($userA)->get(route('appointments.show', $appointment))->assertForbidden();
    $this->actingAs($userB)->get(route('appointments.show', $appointment))->assertOk();
    $this->actingAs($userC)->get(route('appointments.show', $appointment))->assertForbidden();

    $this->actingAs($userA)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_appointments', 0)->has('latestAppointments', 0));
    $this->actingAs($userB)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_appointments', 1)->where('latestAppointments.0.id', $appointment->id));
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

test('target outside appointment service is rejected without changing ownership or audit', function () {
    [$owner, $staffA] = dispositionStaff('Pegawai A');
    [, $staffFromOtherService] = dispositionStaff('Pegawai Layanan Lain');
    $appointment = dispositionAppointment($staffA);

    $this->actingAs($owner)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffFromOtherService->id,
    ])->assertSessionHasErrors('target_staff_id');

    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staffA->id)
        ->and($appointment->original_staff_id)->toBeNull()
        ->and($appointment->logs)->toHaveCount(0);
});

test('owner outside appointment service cannot bypass service guard', function () {
    [$owner, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $appointment = dispositionAppointment($staffA);
    $staffA->services()->detach($appointment->service_id);
    assignDispositionService($staffB, $appointment);

    $this->actingAs($owner)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffB->id,
    ])->assertSessionHas('error', 'Anda tidak terdaftar menangani layanan janji temu ini.');

    expect($appointment->fresh()->staff_id)->toBe($staffA->id)
        ->and($appointment->original_staff_id)->toBeNull()
        ->and($appointment->logs)->toHaveCount(0);
});

test('disposition dropdown contains only active staff assigned to appointment service', function () {
    [$owner, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    [, $otherServiceStaff] = dispositionStaff('Pegawai Layanan Lain');
    [, $inactive] = dispositionStaff('Pegawai Nonaktif');
    $appointment = dispositionAppointment($staffA);
    assignDispositionService($staffB, $appointment);
    assignDispositionService($inactive, $appointment);
    $inactive->update(['is_active' => false]);

    $this->actingAs($owner)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->has('disposition_staff', 1)
        ->where('disposition_staff.0.id', $staffB->id)
        ->where('disposition_staff.0.name', $staffB->name)
        ->missing('disposition_staff.0.email'));
});

test('visitor pages use active staff after disposition without exposing internal audit', function () {
    [$staffUser, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $visitorUser->id]);
    $otherVisitorUser = User::factory()->create();
    $otherVisitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $otherVisitorUser->id]);
    $appointment = dispositionAppointment($staffA);
    $appointment->update(['visitor_id' => $visitor->id]);
    assignDispositionService($staffB, $appointment);

    app(AppointmentWorkflowService::class)->dispose($appointment, $staffB, 'Internal', $staffUser);

    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staffB->id)
        ->and($appointment->original_staff_id)->toBe($staffA->id)
        ->and($appointment->visitor_id)->toBe($visitor->id)
        ->and($appointment->status)->toBe('Pending');

    $this->actingAs($visitorUser)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->where('appointment.staff.id', $staffB->id)
        ->where('appointment.staff.name', $staffB->name)
        ->missing('appointment.original_staff_id')
        ->missing('appointment.original_staff')
        ->missing('appointment.logs'));

    $this->actingAs($visitorUser)->get(route('appointments.index'))->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/index')
        ->has('appointments.data', 1)
        ->where('appointments.data.0.id', $appointment->id)
        ->where('appointments.data.0.staff.id', $staffB->id)
        ->where('appointments.data.0.staff.name', $staffB->name)
        ->missing('appointments.data.0.original_staff_id'));

    $this->actingAs($otherVisitorUser)->get(route('appointments.show', $appointment))->assertForbidden();
});

test('administrator follows staff-only disposition authorization', function () {
    [, $staffA] = dispositionStaff('Pegawai A');
    [, $staffB] = dispositionStaff('Pegawai B');
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $appointment = dispositionAppointment($staffA);
    assignDispositionService($staffB, $appointment);

    $this->actingAs($admin)->post(route('appointments.dispose', $appointment), [
        'target_staff_id' => $staffB->id,
    ])->assertForbidden();
});

test('target and lifecycle validation reject self inactive unknown and terminal disposition', function () {
    [$owner, $staffA] = dispositionStaff('Pegawai A');
    [, $inactive] = dispositionStaff('Pegawai Nonaktif');
    $inactive->update(['is_active' => false]);
    [, $staffB] = dispositionStaff('Pegawai B');
    $pending = dispositionAppointment($staffA);
    assignDispositionService($inactive, $pending);
    assignDispositionService($staffB, $pending);

    $this->actingAs($owner)->post(route('appointments.dispose', $pending), ['target_staff_id' => $staffA->id])->assertSessionHasErrors('target_staff_id');
    $this->actingAs($owner)->post(route('appointments.dispose', $pending), ['target_staff_id' => $inactive->id])->assertSessionHasErrors('target_staff_id');
    $this->actingAs($owner)->post(route('appointments.dispose', $pending), ['target_staff_id' => fake()->uuid()])->assertSessionHasErrors('target_staff_id');

    foreach (['Completed', 'Cancelled', 'Rejected', 'No Show'] as $status) {
        $terminal = dispositionAppointment($staffA, $status);
        assignDispositionService($staffB, $terminal);
        $this->actingAs($owner)->post(route('appointments.dispose', $terminal), ['target_staff_id' => $staffB->id])
            ->assertSessionHas('error');
        expect($terminal->fresh()->staff_id)->toBe($staffA->id)->and($terminal->logs)->toHaveCount(0);
    }
});
