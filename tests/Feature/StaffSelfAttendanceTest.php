<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function selfAttendanceUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('staff attendance page and check in are removed even for linked staff', function () {
    $user = selfAttendanceUser(RoleName::STAFF);
    Staff::factory()->create(['user_id' => $user]);
    $other = StaffAttendance::factory()->create();
    $this->actingAs($user)->post('/pegawai/absen', [
        'staff_id' => $other->staff_id, 'attendance_date' => '2020-01-01', 'status' => 'absent',
    ])->assertNotFound();
    $this->get('/pegawai/absen')->assertNotFound();
    expect(Route::has('staff.attendance.index'))->toBeFalse()
        ->and(Route::has('staff.attendance.store'))->toBeFalse()
        ->and(StaffAttendance::count())->toBe(1)->and(TeamAttendance::count())->toBe(0);
});

test('legacy absent attendance cannot be overwritten by removed self check in', function () {
    $user = selfAttendanceUser(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $user]);
    $attendance = StaffAttendance::factory()->create(['staff_id' => $staff, 'status' => StaffAttendanceStatus::Absent]);
    $original = $attendance->fresh()->getAttributes();
    $this->actingAs($user)->post('/pegawai/absen')->assertNotFound();
    $this->post('/staff-attendances/self-check-in')->assertNotFound();
    expect($attendance->fresh()->getAttributes())->toBe($original)->and(StaffAttendance::count())->toBe(1);
});

test('non staff and unlinked staff cannot access removed self attendance', function () {
    foreach ([RoleName::ADMINISTRATOR, RoleName::STAFF, RoleName::FRONT_OFFICE, RoleName::REGISTERED_VISITOR] as $role) {
        $this->actingAs(selfAttendanceUser($role))->get('/pegawai/absen')->assertNotFound();
        $this->post('/pegawai/absen')->assertNotFound();
    }
});

test('legacy summary period and pagination cannot expose personal attendance history', function () {
    $user = selfAttendanceUser(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $user]);
    foreach (range(1, 11) as $day) {
        StaffAttendance::factory()->create([
            'staff_id' => $staff, 'attendance_date' => sprintf('2026-09-%02d', $day),
            'status' => $day <= 8 ? StaffAttendanceStatus::Present : StaffAttendanceStatus::Absent,
        ]);
    }
    StaffAttendance::factory()->create();
    $this->actingAs($user)->get('/pegawai/absen?period=custom&start_date=2026-09-01&end_date=2026-09-30&page=2')->assertNotFound();
    expect(StaffAttendance::count())->toBe(12)
        ->and(StaffAttendance::where('staff_id', $staff->id)->where('status', 'present')->count())->toBe(8);
});
