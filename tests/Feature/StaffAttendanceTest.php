<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\RbacService;
use App\Services\StaffAttendanceService;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function attendanceUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('administrator and front office can record attendance', function (RoleName $role) {
    $user = attendanceUser($role);
    $staff = Staff::factory()->create(['is_active' => true]);

    $this->actingAs($user)->post(route('staff-attendances.store'), [
        'staff_id' => $staff->id,
        'attendance_date' => '2026-09-05',
        'status' => StaffAttendanceStatus::Present->value,
    ])->assertRedirect();

    $attendance = StaffAttendance::query()->firstOrFail();
    expect($attendance->recorded_by)->toBe($user->id)
        ->and($attendance->updated_by)->toBeNull()
        ->and($attendance->logs)->toHaveCount(1)
        ->and($attendance->logs->first()->previous_status)->toBeNull()
        ->and($attendance->logs->first()->new_status)->toBe(StaffAttendanceStatus::Present)
        ->and($attendance->logs->first()->changed_by)->toBe($user->id);
})->with([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE]);

test('staff and visitor cannot record or update attendance', function (RoleName $role) {
    $user = attendanceUser($role);
    $staff = Staff::factory()->create(['is_active' => true]);
    $attendance = StaffAttendance::factory()->create();

    $this->actingAs($user)->post(route('staff-attendances.store'), [
        'staff_id' => $staff->id,
        'attendance_date' => '2026-09-05',
        'status' => StaffAttendanceStatus::Present->value,
    ])->assertForbidden();

    $this->actingAs($user)->patch(route('staff-attendances.update', $attendance), [
        'status' => StaffAttendanceStatus::Absent->value,
    ])->assertForbidden();
})->with([RoleName::STAFF, RoleName::REGISTERED_VISITOR]);

test('status change creates log and preserves original recorder', function () {
    $recorder = attendanceUser(RoleName::FRONT_OFFICE);
    $updater = attendanceUser(RoleName::ADMINISTRATOR);
    $attendance = app(StaffAttendanceService::class)->recordAttendance(
        Staff::factory()->create(),
        '2026-09-05',
        StaffAttendanceStatus::Present,
        $recorder,
    );
    $recordedAt = $attendance->recorded_at;

    $this->actingAs($updater)->patch(route('staff-attendances.update', $attendance), [
        'status' => StaffAttendanceStatus::Absent->value,
    ])->assertRedirect();

    $attendance->refresh();
    expect($attendance->recorded_by)->toBe($recorder->id)
        ->and($attendance->recorded_at->equalTo($recordedAt))->toBeTrue()
        ->and($attendance->updated_by)->toBe($updater->id)
        ->and($attendance->logs)->toHaveCount(2)
        ->and($attendance->logs->last()->previous_status)->toBe(StaffAttendanceStatus::Present)
        ->and($attendance->logs->last()->new_status)->toBe(StaffAttendanceStatus::Absent)
        ->and($attendance->logs->last()->changed_by)->toBe($updater->id);
});

test('same status update does not create another log', function () {
    $user = attendanceUser(RoleName::FRONT_OFFICE);
    $attendance = StaffAttendance::factory()->create([
        'status' => StaffAttendanceStatus::Present,
        'recorded_by' => $user->id,
    ]);

    app(StaffAttendanceService::class)->updateAttendanceStatus($attendance, StaffAttendanceStatus::Present, $user);

    expect($attendance->logs()->count())->toBe(1)
        ->and($attendance->updated_by)->toBeNull();
});

test('date query includes active unrecorded staff without creating attendance', function () {
    $recordedStaff = Staff::factory()->create(['is_active' => true]);
    $unrecordedStaff = Staff::factory()->create(['is_active' => true]);
    Staff::factory()->create(['is_active' => false]);
    StaffAttendance::factory()->create([
        'staff_id' => $recordedStaff->id,
        'attendance_date' => '2026-09-05',
    ]);

    $result = app(StaffAttendanceService::class)->getAttendanceForDate('2026-09-05');
    $unrecorded = $result->firstWhere('id', $unrecordedStaff->id);

    expect($result)->toHaveCount(2)
        ->and($unrecorded['attendance']['id'])->toBeNull()
        ->and($unrecorded['attendance']['status'])->toBeNull()
        ->and(StaffAttendance::query()->count())->toBe(1);
});

test('administrator and front office can open service attendance detail', function (RoleName $role) {
    $user = attendanceUser($role);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => '2026-09-05',
        'status' => StaffAttendanceStatus::Present,
        'recorded_by' => $user->id,
    ]);

    $this->actingAs($user)->get(route('staff-attendances.services.show', [
        'service' => $service,
        'date' => '2026-09-05',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff-attendances/show')
        ->where('service.id', $service->id)
        ->where('service.staff.0.id', $staff->id)
        ->where('service.staff.0.attendance.status', 'present'));
})->with([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE]);

test('staff cannot open service attendance detail', function () {
    $staffUser = attendanceUser(RoleName::STAFF);
    $service = Service::factory()->create(['is_active' => true]);

    $this->actingAs($staffUser)->get(route('staff-attendances.services.show', $service))->assertForbidden();
});

test('duplicate attendance is rejected by validation and database constraint', function () {
    $user = attendanceUser(RoleName::ADMINISTRATOR);
    $attendance = StaffAttendance::factory()->create([
        'attendance_date' => '2026-09-05',
        'recorded_by' => $user->id,
    ]);

    $this->actingAs($user)->post(route('staff-attendances.store'), [
        'staff_id' => $attendance->staff_id,
        'attendance_date' => '2026-09-05',
        'status' => StaffAttendanceStatus::Absent->value,
    ])->assertSessionHasErrors('attendance_date');

    expect(fn () => StaffAttendance::factory()->create([
        'staff_id' => $attendance->staff_id,
        'attendance_date' => '2026-09-05',
        'recorded_by' => $user->id,
    ]))->toThrow(QueryException::class);
});
