<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function selfAttendanceUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('staff attendance page and check in are scoped to linked staff', function () {
    Date::setTestNow('2026-09-13 01:12:34 UTC');
    $user = selfAttendanceUser(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    $other = Staff::factory()->create();
    StaffAttendance::factory()->create(['staff_id' => $other->id, 'attendance_date' => '2026-09-12']);

    $this->actingAs($user)->post(route('staff.attendance.store'), [
        'staff_id' => $other->id,
        'attendance_date' => '2020-01-01',
        'status' => 'absent',
    ])->assertRedirect();
    $this->actingAs($user)->post(route('staff.attendance.store'))->assertRedirect();

    $attendance = StaffAttendance::query()->where('staff_id', $staff->id)->sole();
    expect($attendance->attendance_date->toDateString())->toBe('2026-09-13')
        ->and($attendance->status)->toBe(StaffAttendanceStatus::Present)
        ->and($attendance->recorded_by)->toBe($user->id)
        ->and(StaffAttendance::query()->where('staff_id', $staff->id)->count())->toBe(1);

    $this->actingAs($user)->get(route('staff.attendance.index'))->assertInertia(fn (Assert $page) => $page
        ->component('staff-self-attendance/index')
        ->where('today.status', 'present')
        ->has('attendances.data', 1)
        ->missing('attendances.data.0.staff_id'));
});

test('absent attendance cannot be overwritten by self check in', function () {
    Date::setTestNow('2026-09-13 01:00:00 UTC');
    $user = selfAttendanceUser(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $user->id]);
    $admin = selfAttendanceUser(RoleName::ADMINISTRATOR);
    $attendance = StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => '2026-09-13',
        'status' => StaffAttendanceStatus::Absent,
        'recorded_by' => $admin->id,
    ]);

    $this->actingAs($user)->post(route('staff.attendance.store'))->assertRedirect();

    expect($attendance->refresh()->status)->toBe(StaffAttendanceStatus::Absent)
        ->and(StaffAttendance::query()->where('staff_id', $staff->id)->count())->toBe(1);
});

test('non staff and unlinked staff cannot access self attendance', function () {
    $admin = selfAttendanceUser(RoleName::ADMINISTRATOR);
    $this->actingAs($admin)->get(route('staff.attendance.index'))->assertForbidden();
    $this->actingAs($admin)->post(route('staff.attendance.store'))->assertForbidden();

    $staffUser = selfAttendanceUser(RoleName::STAFF);
    $this->actingAs($staffUser)->get(route('staff.attendance.index'))->assertStatus(422);
    $this->actingAs($staffUser)->post(route('staff.attendance.store'))->assertStatus(422);
});

test('summary period percentage and pagination remain staff scoped', function () {
    $user = selfAttendanceUser(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $user->id]);
    $other = Staff::factory()->create();
    $admin = selfAttendanceUser(RoleName::ADMINISTRATOR);

    foreach (range(1, 11) as $day) {
        StaffAttendance::factory()->create([
            'staff_id' => $staff->id,
            'attendance_date' => sprintf('2026-09-%02d', $day),
            'status' => $day <= 8 ? StaffAttendanceStatus::Present : StaffAttendanceStatus::Absent,
            'recorded_by' => $admin->id,
        ]);
    }
    StaffAttendance::factory()->create(['staff_id' => $other->id, 'attendance_date' => '2026-09-01']);

    $this->actingAs($user)->get(route('staff.attendance.index', [
        'period' => 'custom', 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'page' => 2,
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', 11)
        ->where('summary.present', 8)
        ->where('summary.absent', 3)
        ->where('summary.percentage', 72.7)
        ->has('attendances.data', 1));
});
