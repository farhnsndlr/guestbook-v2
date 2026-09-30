<?php

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Appointment;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use App\Services\StaffAttendanceService;
use App\Services\StaffService;
use App\Services\UserEnrollmentService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function createAdminUser(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    return $admin;
}

test('regression: updating staff name from Manajemen Pegawai updates user, staff, and absensi', function () {
    $admin = createAdminUser();
    $position = Position::factory()->create();

    $user = User::factory()->create([
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
    ]);
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'user_id' => $user->id,
        'position_id' => $position->id,
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $service = Service::factory()->create();
    $staff->services()->attach($service);

    // Record attendance with previous name
    $attendanceService = app(StaffAttendanceService::class);
    $attendanceService->recordAttendance($staff, '2026-09-09', StaffAttendanceStatus::Present, $admin);

    // 1. Admin updates employee name from Manajemen Pegawai (PUT /staff/{id})
    $this->actingAs($admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => 'Sri Suning Kusumawardani',
        'email' => 'srisuning.baru@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ])->assertRedirect(route('staff.index'));

    // 2. Staff and User database records are immediately synchronized
    $staff->refresh();
    $user->refresh();

    expect($staff->name)->toBe('Sri Suning Kusumawardani')
        ->and($staff->email)->toBe('srisuning.baru@ditdaya.kemdiktisaintek.go.id')
        ->and($user->name)->toBe('Sri Suning Kusumawardani')
        ->and($user->email)->toBe('srisuning.baru@ditdaya.kemdiktisaintek.go.id');

    // 3. Absensi Pegawai service immediately displays the updated name
    $attendances = $attendanceService->getAttendanceForDate('2026-09-09');
    $staffCard = $attendances->firstWhere('id', $staff->id);

    expect($staffCard)->not->toBeNull()
        ->and($staffCard['name'])->toBe('Sri Suning Kusumawardani')
        ->and($staffCard['attendance']['status'])->toBe(StaffAttendanceStatus::Present->value);

    // 4. Absensi page (GET /staff-attendances) renders the updated name in Inertia props
    $this->actingAs($admin)->get(route('staff-attendances.services.show', ['service' => $service, 'date' => '2026-09-09']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('staff-attendances/show')
            ->where('staff.data.0.name', 'Sri Suning Kusumawardani')
        );
});

test('regression: updating user name from Manajemen Pengguna updates user, staff, and absensi', function () {
    $admin = createAdminUser();
    $position = Position::factory()->create();

    $user = User::factory()->create([
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
    ]);
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'user_id' => $user->id,
        'position_id' => $position->id,
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $service = Service::factory()->create();
    $staff->services()->attach($service);

    // Record attendance
    $attendanceService = app(StaffAttendanceService::class);
    $attendanceService->recordAttendance($staff, '2026-09-09', StaffAttendanceStatus::Present, $admin);

    // 1. Admin updates user from Manajemen Pengguna (PUT /users/{id})
    $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => 'Sri Suning Kusumawardani',
        'email' => 'srisuning.baru@ditdaya.kemdiktisaintek.go.id',
        'role' => RoleName::STAFF->value,
        'staff_id' => $staff->id,
        'position_id' => $position->id,
    ])->assertRedirect(route('users.show', $user));

    // 2. Both User and Staff models are updated
    $user->refresh();
    $staff->refresh();

    expect($user->name)->toBe('Sri Suning Kusumawardani')
        ->and($user->email)->toBe('srisuning.baru@ditdaya.kemdiktisaintek.go.id')
        ->and($staff->name)->toBe('Sri Suning Kusumawardani')
        ->and($staff->email)->toBe('srisuning@ditdaya.kemdiktisaintek.go.id');

    // 3. Absensi Pegawai directly reflects latest name
    $attendances = $attendanceService->getAttendanceForDate('2026-09-09');
    $staffCard = $attendances->firstWhere('id', $staff->id);

    expect($staffCard)->not->toBeNull()
        ->and($staffCard['name'])->toBe('Sri Suning Kusumawardani');

    // 4. Absensi page renders the updated name
    $this->actingAs($admin)->get(route('staff-attendances.services.show', ['service' => $service, 'date' => '2026-09-09']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('staff-attendances/show')
            ->where('staff.data.0.name', 'Sri Suning Kusumawardani')
        );
});

test('regression: updating profile from Settings updates linked staff and absensi', function () {
    $admin = createAdminUser();
    $position = Position::factory()->create();

    $staffUser = User::factory()->create([
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
    ]);
    $staffUser->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'user_id' => $staffUser->id,
        'position_id' => $position->id,
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);

    $attendanceService = app(StaffAttendanceService::class);
    $attendanceService->recordAttendance($staff, '2026-09-09', StaffAttendanceStatus::Present, $admin);

    // Staff updates own profile in Settings
    $this->actingAs($staffUser)->patch(route('profile.update'), [
        'name' => 'Sri Suning Kusumawardani',
        'email' => 'srisuning.settings@ditdaya.kemdiktisaintek.go.id',
    ])->assertRedirect(route('profile.edit'));

    $staffUser->refresh();
    $staff->refresh();

    expect($staffUser->name)->toBe('Sri Suning Kusumawardani')
        ->and($staff->name)->toBe('Sri Suning Kusumawardani')
        ->and($staff->email)->toBe('srisuning.settings@ditdaya.kemdiktisaintek.go.id');

    $attendances = $attendanceService->getAttendanceForDate('2026-09-09');
    expect($attendances->firstWhere('id', $staff->id)['name'])->toBe('Sri Suning Kusumawardani');
});

test('regression: related systems (Appointments, Visits, Search) consistently reflect updated name', function () {
    $admin = createAdminUser();
    $service = Service::factory()->create();
    $position = Position::factory()->create();

    $user = User::factory()->create([
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
    ]);
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'user_id' => $user->id,
        'position_id' => $position->id,
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(2),
        'status' => AppointmentStatus::PENDING->value,
    ]);

    $visit = Visit::factory()->create([
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    // Update name through the transactional management path.
    app(StaffService::class)->update($staff, ['name' => 'Sri Suning Kusumawardani']);

    // Appointment and Visit relationships load the updated name
    $appointment->refresh()->load('staff');
    $visit->refresh()->load('staff');

    expect($appointment->staff->name)->toBe('Sri Suning Kusumawardani')
        ->and($visit->staff->name)->toBe('Sri Suning Kusumawardani');

    // Search by new name works across Staff, Appointment, Visit
    expect(Staff::search('Kusumawardani')->count())->toBe(1)
        ->and(Staff::search('Susumawardani')->count())->toBe(0)
        ->and(Appointment::search('Kusumawardani')->count())->toBe(1)
        ->and(Appointment::search('Susumawardani')->count())->toBe(0)
        ->and(Visit::search('Kusumawardani')->count())->toBe(1)
        ->and(Visit::search('Susumawardani')->count())->toBe(0);
});

test('regression: linking an existing staff profile to a user synchronizes names', function () {
    $user = User::factory()->create([
        'name' => 'Sri Suning Kusumawardani',
        'email' => 'srisuning@ditdaya.kemdiktisaintek.go.id',
    ]);

    $staff = Staff::factory()->create([
        'user_id' => null,
        'name' => 'Sri Suning Susumawardani',
        'email' => 'srisuning.old@ditdaya.kemdiktisaintek.go.id',
    ]);

    app(UserEnrollmentService::class)->enrollAsStaff($user, $staff->id);

    $staff->refresh();
    expect($staff->user_id)->toBe($user->id)
        ->and($staff->name)->toBe('Sri Suning Kusumawardani');
});

test('regression: getAttendanceForDate has no N+1 query issue', function () {
    $admin = createAdminUser();
    $position = Position::factory()->create();

    // Create multiple staff members with attendances
    for ($i = 1; $i <= 5; $i++) {
        $user = User::factory()->create(['name' => "Staff {$i}"]);
        $staff = Staff::factory()->create([
            'user_id' => $user->id,
            'position_id' => $position->id,
            'name' => "Staff {$i}",
            'is_active' => true,
        ]);
        StaffAttendance::factory()->create([
            'staff_id' => $staff->id,
            'attendance_date' => '2026-09-09',
            'recorded_by' => $admin->id,
        ]);
    }

    DB::enableQueryLog();
    $attendanceService = app(StaffAttendanceService::class);
    $result = $attendanceService->getAttendanceForDate('2026-09-09');

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Number of queries is constant O(1), eager-loading staff, user, position, services, attendances, and logs
    expect($queryCount)->toBe(8);

    // Call again with more staff to prove query count does not increase with N
    for ($i = 6; $i <= 8; $i++) {
        $user = User::factory()->create(['name' => "Staff {$i}"]);
        $staff = Staff::factory()->create([
            'user_id' => $user->id,
            'position_id' => $position->id,
            'name' => "Staff {$i}",
            'is_active' => true,
        ]);
        StaffAttendance::factory()->create([
            'staff_id' => $staff->id,
            'attendance_date' => '2026-09-09',
            'recorded_by' => $admin->id,
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $result2 = $attendanceService->getAttendanceForDate('2026-09-09');
    $queryCount2 = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($result2)->toHaveCount(8)
        ->and($queryCount2)->toBe(8);
});
