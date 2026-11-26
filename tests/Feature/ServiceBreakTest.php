<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visitor;
use App\Rules\NotDuringBreakTime;
use App\Services\RbacService;
use App\Services\ServiceBreakService;
use App\Services\TeamManagementService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

// ── ServiceBreakService unit ──

test('isBreakTime returns true during 12:00–12:59 WIB', function () {
    $svc = new ServiceBreakService;
    expect($svc->isBreakTime('2026-10-06 12:00:00'))->toBeTrue();
    expect($svc->isBreakTime('2026-10-06 12:30:00'))->toBeTrue();
    expect($svc->isBreakTime('2026-10-06 12:59:59'))->toBeTrue();
});

test('isBreakTime returns false outside break window', function () {
    $svc = new ServiceBreakService;
    expect($svc->isBreakTime('2026-10-06 11:59:59'))->toBeFalse();
    expect($svc->isBreakTime('2026-10-06 13:00:00'))->toBeFalse();
    expect($svc->isBreakTime('2026-10-06 10:00:00'))->toBeFalse();
    expect($svc->isBreakTime('2026-10-06 16:00:00'))->toBeFalse();
});

test('assertNotBreakTime throws during break', function () {
    $svc = new ServiceBreakService;
    $svc->assertNotBreakTime('2026-10-06 12:30:00');
})->throws(InvalidArgumentException::class);

test('assertNotBreakTime passes outside break', function () {
    $svc = new ServiceBreakService;
    $svc->assertNotBreakTime('2026-10-06 10:00:00');
    expect(true)->toBeTrue();
});

test('break message content is correct', function () {
    $svc = new ServiceBreakService;
    expect($svc->getBreakMessage())->toContain('12.00');
    expect($svc->getBreakMessage())->toContain('13.00');
});

// ── NotDuringBreakTime validation rule ──

test('validation rule rejects scheduled_at during break', function () {
    $rule = new NotDuringBreakTime;
    $failed = false;
    $rule->validate('scheduled_at', '2026-10-06T12:30', function () use (&$failed) {
        $failed = true;
    });
    expect($failed)->toBeTrue();
});

test('validation rule passes scheduled_at outside break', function () {
    $rule = new NotDuringBreakTime;
    $failed = false;
    $rule->validate('scheduled_at', '2026-10-06T10:00', function () use (&$failed) {
        $failed = true;
    });
    expect($failed)->toBeFalse();
});

// ── Walk-in rejection during break ──

test('public guestbook walk-in rejected during break time', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(12, 30, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Istirahat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Break',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670001',
        'telepon' => '081234560001',
        'email' => 'break@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'catatan' => 'Test break time.',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', ServiceBreakService::BREAK_MESSAGE);
    $this->assertDatabaseMissing('visits', ['institution_name' => 'Instansi']);

    $this->travelBack();
});

test('public guestbook walk-in allowed outside break time', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);

    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Normal',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Normal',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670002',
        'telepon' => '081234560002',
        'email' => 'normal@example.com',
        'instansi' => 'PT Normal',
        'jabatan' => 'Manager',
        'layanan_id' => $service->id,
        'catatan' => 'Kunjungan biasa.',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');

    $this->travelBack();
});

test('internal walk-in visit rejected during break time', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(12, 15, 0));

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['code' => 'BREAK-WALKIN', 'queue_prefix' => 'BW', 'is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    presentServiceTeam($service);

    Storage::fake('assignment-letters');
    $response = $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error', ServiceBreakService::BREAK_MESSAGE);
    $this->assertDatabaseMissing('visits', ['visitor_id' => $visitor->id]);

    $this->travelBack();
});

test('internal appointment-based visit allowed during break time', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(12, 30, 0));

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    $team = presentServiceTeam($service);
    app(TeamManagementService::class)->addMember($team, $staff);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    Storage::fake('assignment-letters');
    $response = $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Appointment',
        'appointment_id' => $appointment->id,
        'letter' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf'),
    ]);

    $response->assertRedirect(route('visits.index'));
    $this->assertDatabaseHas('visits', ['visitor_id' => $visitor->id, 'visit_source' => 'Appointment']);

    $this->travelBack();
});

// ── Appointment creation/update rejection during break ──

test('appointment store rejected when scheduled during break time', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    Storage::fake('assignment-letters');
    $breakDate = now()->next(Carbon::TUESDAY)->setTime(12, 30)->format('Y-m-d\TH:i');

    $response = $this->actingAs($admin)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $breakDate,
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
    $this->assertDatabaseMissing('appointments', ['visitor_id' => $visitor->id]);
});

test('appointment store allowed when scheduled outside break time', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    Storage::fake('assignment-letters');
    $team = presentServiceTeam($service);
    app(TeamManagementService::class)->addMember($team, $staff);
    $normalDate = now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($admin)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $normalDate,
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect();
    $response->assertSessionMissing('error');
    $this->assertDatabaseHas('appointments', ['visitor_id' => $visitor->id]);
});

test('appointment update rejected when rescheduled to break time', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
        'scheduled_at' => now()->next(Carbon::WEDNESDAY)->setTime(10, 0),
    ]);

    $breakDate = now()->next(Carbon::TUESDAY)->setTime(12, 45)->format('Y-m-d\TH:i');
    $response = $this->actingAs($admin)->put(route('appointments.update', $appointment), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $breakDate,
    ]);

    $response->assertSessionHasErrors('scheduled_at');
});

test('appointment reschedule rejected when new time is break time', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
        'scheduled_at' => now()->next(Carbon::WEDNESDAY)->setTime(10, 0),
    ]);

    $breakDate = now()->next(Carbon::THURSDAY)->setTime(12, 0)->format('Y-m-d\TH:i');
    $response = $this->actingAs($admin)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $breakDate,
    ]);

    $response->assertSessionHasErrors('scheduled_at');
    expect($appointment->fresh()->scheduled_at->format('H:i'))->toBe('10:00');
});

test('appointment reschedule allowed when new time is outside break', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
        'scheduled_at' => now()->next(Carbon::WEDNESDAY)->setTime(10, 0),
    ]);

    $newDate = now()->next(Carbon::THURSDAY)->setTime(14, 0)->format('Y-m-d\TH:i');
    $response = $this->actingAs($admin)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newDate,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect($appointment->fresh()->scheduled_at->format('H:i'))->toBe('14:00');
});

// ── Frontend props: guestbook ──

test('guestbook page receives isBreak and breakMessage props', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(12, 30, 0));

    $response = $this->get(route('guestbook.create'));
    $response->assertOk();

    $page = $response->viewData('page');
    expect($page['props']['isBreak'])->toBeTrue();
    expect($page['props']['breakMessage'])->toBeString();
    expect($page['props']['breakMessage'])->toContain('12.00');

    $this->travelBack();
});

test('guestbook page isBreak false outside break', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $response = $this->get(route('guestbook.create'));
    $response->assertOk();

    $page = $response->viewData('page');
    expect($page['props']['isBreak'])->toBeFalse();

    $this->travelBack();
});

// ── Priority validation order ──

test('validation priority: closed day before break time', function () {
    Storage::fake('assignment-letters');
    // Friday 12:30 WIB — day is closed, so break message should NOT be the error
    $this->travelTo(now()->next('Friday')->setTimezone('Asia/Jakarta')->setTime(12, 30, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Jumat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Jumat',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670003',
        'telepon' => '081234560003',
        'email' => 'jumat@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $error = session('error');
    expect($error)->toContain('Jumat');
    expect($error)->not->toContain('istirahat');

    $this->travelBack();
});

test('validation priority: outside hours before break time', function () {
    Storage::fake('assignment-letters');
    // Monday 07:00 WIB — before open, not break time
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(7, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Pagi',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Pagi',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670004',
        'telepon' => '081234560004',
        'email' => 'pagi@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $error = session('error');
    expect($error)->toContain('belum dibuka');
    expect($error)->not->toContain('istirahat');

    $this->travelBack();
});

// ── Boundary: 13:00 is NOT break ──

test('walk-in allowed at exactly 13:00 WIB (break ended)', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(13, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);

    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Siang',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Siang',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670005',
        'telepon' => '081234560005',
        'email' => 'siang@example.com',
        'instansi' => 'PT Siang',
        'jabatan' => 'Direktur',
        'layanan_id' => $service->id,
        'catatan' => 'Tepat setelah istirahat.',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');

    $this->travelBack();
});

test('appointment scheduled at exactly 13:00 is allowed', function () {
    $rule = new NotDuringBreakTime;
    $failed = false;
    $rule->validate('scheduled_at', '2026-10-06T13:00', function () use (&$failed) {
        $failed = true;
    });
    expect($failed)->toBeFalse();
});

test('appointment scheduled at exactly 12:00 is rejected', function () {
    $rule = new NotDuringBreakTime;
    $failed = false;
    $rule->validate('scheduled_at', '2026-10-06T12:00', function () use (&$failed) {
        $failed = true;
    });
    expect($failed)->toBeTrue();
});

// ── Internal data not leaked ──

test('break info does not leak internal data to public', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(12, 30, 0));

    $response = $this->get(route('guestbook.create'));
    $page = $response->viewData('page');
    $props = $page['props'];

    // Should have break info
    expect($props['isBreak'])->toBeTrue();
    expect($props['breakMessage'])->toBeString();

    // Should NOT have internal data
    expect($props)->not->toHaveKey('teams');
    expect($props)->not->toHaveKey('staff');
    expect($props)->not->toHaveKey('teamAttendances');

    $this->travelBack();
});

// ── Specific Boundary Verification (Section I) ──

test('public walk-in rejected at 12:00:00 and 12:59:59 boundaries', function (string $time) {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTimeFromTimeString($time));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    presentServiceTeam($service);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => "Tamu {$time}",
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Batas',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345678888',
        'telepon' => '081234568888',
        'email' => 'boundary@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', ServiceBreakService::BREAK_MESSAGE);

    $this->travelBack();
})->with(['12:00:00', '12:59:59']);

test('public walk-in allowed at 11:59:59 boundary', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(11, 59, 59));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
    presentServiceTeam($service);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Sebelum Istirahat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Sebelum',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345679999',
        'telepon' => '081234569999',
        'email' => 'sebelum@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');

    $this->travelBack();
});

test('appointment create rejects 12:00, 12:30, 12:59 and allows 11:00, 13:00', function (string $time, bool $shouldPass) {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    Storage::fake('assignment-letters');
    $team = presentServiceTeam($service);
    app(TeamManagementService::class)->addMember($team, $staff);
    [$hour, $minute] = explode(':', $time);
    $scheduleDate = now()->next(Carbon::TUESDAY)->setTime((int) $hour, (int) $minute)->format('Y-m-d\TH:i');

    $response = $this->actingAs($admin)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $scheduleDate,
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    if ($shouldPass) {
        $response->assertRedirect();
        $response->assertSessionMissing('error');
    } else {
        $response->assertSessionHasErrors('scheduled_at');
    }
})->with([
    ['12:00', false],
    ['12:30', false],
    ['12:59', false],
    ['11:00', true],
    ['13:00', true],
]);

test('appointment update to 12:15 is rejected with atomic rollback', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service1 = Service::factory()->create(['is_active' => true]);
    $service2 = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach([$service1->id, $service2->id]);

    $originalScheduled = now()->next(Carbon::WEDNESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service1->id,
        'status' => 'Pending',
        'scheduled_at' => $originalScheduled,
        'purpose' => 'Konsultasi awal',
    ]);

    $invalidTime = now()->next(Carbon::WEDNESDAY)->setTime(12, 15)->format('Y-m-d\TH:i');

    $response = $this->actingAs($admin)->put(route('appointments.update', $appointment), [
        'staff_id' => $staff->id,
        'service_id' => $service2->id,
        'scheduled_at' => $invalidTime,
        'purpose' => 'Konsultasi diubah',
    ]);

    $response->assertSessionHasErrors('scheduled_at');

    $appointment->refresh();
    expect($appointment->service_id)->toBe($service1->id)
        ->and($appointment->purpose)->toBe('Konsultasi awal')
        ->and($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($originalScheduled);
});

test('appointment reschedule to 12:45 is rejected and preserves original schedule and logs', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $originalScheduled = now()->next(Carbon::WEDNESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => $originalScheduled,
    ]);

    $invalidTime = now()->next(Carbon::THURSDAY)->setTime(12, 45)->format('Y-m-d\TH:i');

    $response = $this->actingAs($admin)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $invalidTime,
        'remarks' => 'Coba ubah ke jam istirahat',
    ]);

    $response->assertSessionHasErrors('scheduled_at');

    $appointment->refresh();
    expect($appointment->status)->toBe('Approved')
        ->and($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($originalScheduled)
        ->and($appointment->logs)->toHaveCount(0);
});

test('validation priority: outside hours (17:00) gives closed message, not break message', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(17, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Sore',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Sore',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345677000',
        'telepon' => '081234567000',
        'email' => 'sore@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $error = session('error');
    expect($error)->toContain('sudah ditutup')
        ->and($error)->not->toContain('istirahat');

    $this->travelBack();
});

test('validation priority: within hours but team absent gives unavailable message, not break message', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    // Team attendance marked as absent
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'absent']);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Tim Kosong',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Kosong',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345676000',
        'telepon' => '081234566000',
        'email' => 'kosong@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $error = session('error');
    expect($error)->toBe('Layanan kunjungan langsung saat ini tidak tersedia.');

    $this->travelBack();
});

test('edge case: manipulative client timestamp does not bypass break validation', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(12, 30, 0));

    $service = Service::factory()->create(['is_active' => true]);
    presentServiceTeam($service);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Curang',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Curang',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345675000',
        'telepon' => '081234565000',
        'email' => 'curang@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'client_time' => '10:00:00',
        'current_time' => '2026-10-06 10:00:00',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', ServiceBreakService::BREAK_MESSAGE);

    $this->travelBack();
});

test('edge case: UTC timestamp representing 12:30 WIB is rejected', function () {
    // 05:30:00 UTC = 12:30:00 WIB
    $utcString = '2026-10-06T05:30:00Z';
    $rule = new NotDuringBreakTime;
    $failed = false;
    $rule->validate('scheduled_at', $utcString, function () use (&$failed) {
        $failed = true;
    });
    expect($failed)->toBeTrue();
});

test('edge case: legacy appointment at 12:30 WIB can still be viewed and approved', function () {
    Storage::fake('assignment-letters');

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff->id, 'is_active' => true]);
    $staff->services()->attach($service->id);

    $legacyAppointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_by' => $admin->id,
        'assigned_at' => now(),
        'service_id' => $service->id,
        'status' => 'Pending',
        'scheduled_at' => now()->next(Carbon::WEDNESDAY)->setTime(12, 30),
    ]);

    $path = "assignment-letters/legacy-break-{$legacyAppointment->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $legacyAppointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    // Can still view detail
    $this->actingAs($admin)->get(route('appointments.show', $legacyAppointment))->assertOk();

    // Can still approve without exploding
    $this->actingAs($admin)->post(route('appointments.approve', $legacyAppointment))
        ->assertRedirect();

    expect($legacyAppointment->fresh()->status)->toBe('Approved');
});
