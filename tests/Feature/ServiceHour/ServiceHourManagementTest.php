<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Position;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();

    // Ensure default 7 days of service hours exist
    $defaults = [
        ['day_of_week' => 1, 'day_name' => 'Senin', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
        ['day_of_week' => 2, 'day_name' => 'Selasa', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
        ['day_of_week' => 3, 'day_name' => 'Rabu', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
        ['day_of_week' => 4, 'day_name' => 'Kamis', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
        ['day_of_week' => 5, 'day_name' => 'Jumat', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Hari nonaktif'],
        ['day_of_week' => 6, 'day_name' => 'Sabtu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Hari libur'],
        ['day_of_week' => 7, 'day_name' => 'Minggu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Hari libur'],
    ];

    foreach ($defaults as $item) {
        ServiceHour::updateOrCreate(
            ['day_of_week' => $item['day_of_week']],
            $item,
        );
    }
});

afterEach(function () {
    $this->travelBack();
});

test('unauthenticated user is redirected to login from service hours page', function () {
    $this->get(route('service-hours.index'))->assertRedirect(route('login'));
    $this->put(route('service-hours.update'), [])->assertRedirect(route('login'));
});

test('administrator can access kelola waktu layanan page', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('service-hours.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('service-hours/index')
        ->has('schedules', 7)
        ->has('summary')
        ->has('currentStatus')
        ->where('layout_variant', 'admin'),
    );
});

test('front office can access kelola waktu layanan page with front_office layout', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($frontOffice)->get(route('service-hours.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('service-hours/index')
        ->has('schedules', 7)
        ->has('summary')
        ->has('currentStatus')
        ->where('layout_variant', 'front_office'),
    );
});

test('staff is forbidden from accessing kelola waktu layanan page', function () {
    $position = Position::factory()->create();
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    Staff::factory()->create([
        'user_id' => $staffUser->id,
        'position_id' => $position->id,
    ]);

    $this->actingAs($staffUser)
        ->get(route('service-hours.index'))
        ->assertForbidden();
});

test('registered visitor is forbidden from accessing kelola waktu layanan page', function () {
    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($visitor)
        ->get(route('service-hours.index'))
        ->assertForbidden();
});

test('guestbook exposes current day configured closing time', function (string $date, int $day, string $closeTime) {
    ServiceHour::where('day_of_week', $day)->update([
        'is_active' => true,
        'open_time' => '08:00',
        'close_time' => $closeTime,
    ]);
    $this->travelTo(Carbon::parse("{$date} 10:00:00", 'Asia/Jakarta'));

    $this->get(route('guestbook.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('isClosed', false)
            ->where('currentServiceSchedule', [
                'is_active' => true,
                'open_time' => '08:00',
                'close_time' => $closeTime,
            ]));
})->with([
    ['2026-09-12', 6, '23:00'],
    ['2026-09-14', 1, '17:30'],
]);

test('guestbook closing time reflects service hour configuration changes', function () {
    $this->travelTo(Carbon::parse('2026-09-14 10:00:00', 'Asia/Jakarta'));
    ServiceHour::where('day_of_week', 1)->update(['close_time' => '21:15']);

    $this->get(route('guestbook.create'))
        ->assertInertia(fn (Assert $page) => $page->where('currentServiceSchedule.close_time', '21:15'));
});

test('guestbook identifies inactive current day without exposing false service hours', function () {
    $this->travelTo(Carbon::parse('2026-09-13 10:00:00', 'Asia/Jakarta'));

    $this->get(route('guestbook.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('isClosed', true)
            ->where('currentServiceSchedule.is_active', false));
});

test('administrator can update service hours configuration', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $schedulesPayload = [
        ['day_of_week' => 1, 'is_active' => true, 'open_time' => '07:30', 'close_time' => '15:30', 'notes' => 'Senin baru'],
        ['day_of_week' => 2, 'is_active' => true, 'open_time' => '07:30', 'close_time' => '15:30', 'notes' => 'Selasa baru'],
        ['day_of_week' => 3, 'is_active' => true, 'open_time' => '07:30', 'close_time' => '15:30', 'notes' => 'Rabu baru'],
        ['day_of_week' => 4, 'is_active' => true, 'open_time' => '07:30', 'close_time' => '15:30', 'notes' => 'Kamis baru'],
        ['day_of_week' => 5, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '11:30', 'notes' => 'Jumat dibuka pagi'],
        ['day_of_week' => 6, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Sabtu libur'],
        ['day_of_week' => 7, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Minggu libur'],
    ];

    $response = $this->actingAs($admin)
        ->from(route('service-hours.index'))
        ->put(route('service-hours.update'), [
            'schedules' => $schedulesPayload,
        ]);

    $response->assertRedirect(route('service-hours.index'));
    $response->assertSessionHas('success');

    // Verify Friday is now active in database
    $friday = ServiceHour::forDay(5);
    expect($friday->is_active)->toBeTrue();
    expect($friday->open_time)->toBe('08:00');
    expect($friday->close_time)->toBe('11:30');
    expect($friday->notes)->toBe('Jumat dibuka pagi');

    // Verify Monday updated
    $monday = ServiceHour::forDay(1);
    expect($monday->open_time)->toBe('07:30');
    expect($monday->close_time)->toBe('15:30');
});

test('front office can update service hours configuration', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $schedulesPayload = [
        ['day_of_week' => 1, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Senin'],
        ['day_of_week' => 2, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Selasa'],
        ['day_of_week' => 3, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Rabu'],
        ['day_of_week' => 4, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Kamis dinonaktifkan'],
        ['day_of_week' => 5, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Jumat nonaktif'],
        ['day_of_week' => 6, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Sabtu libur'],
        ['day_of_week' => 7, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Minggu libur'],
    ];

    $response = $this->actingAs($frontOffice)
        ->from(route('service-hours.index'))
        ->put(route('service-hours.update'), [
            'schedules' => $schedulesPayload,
        ]);

    $response->assertRedirect(route('service-hours.index'));
    $response->assertSessionHas('success');

    $thursday = ServiceHour::forDay(4);
    expect($thursday->is_active)->toBeFalse();
    expect($thursday->notes)->toBe('Kamis dinonaktifkan');
});

test('staff and registered visitor cannot update service hours', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $schedulesPayload = array_map(fn ($i) => [
        'day_of_week' => $i,
        'is_active' => true,
        'open_time' => '08:00',
        'close_time' => '16:00',
    ], range(1, 7));

    $this->actingAs($staff)
        ->put(route('service-hours.update'), ['schedules' => $schedulesPayload])
        ->assertForbidden();

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($visitor)
        ->put(route('service-hours.update'), ['schedules' => $schedulesPayload])
        ->assertForbidden();
});

test('updating service hours validates time formats and close_time after open_time', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // close_time before open_time
    $invalidPayload = [
        ['day_of_week' => 1, 'is_active' => true, 'open_time' => '16:00', 'close_time' => '08:00'],
        ['day_of_week' => 2, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00'],
        ['day_of_week' => 3, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00'],
        ['day_of_week' => 4, 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00'],
        ['day_of_week' => 5, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00'],
        ['day_of_week' => 6, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00'],
        ['day_of_week' => 7, 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00'],
    ];

    $response = $this->actingAs($admin)
        ->put(route('service-hours.update'), [
            'schedules' => $invalidPayload,
        ]);

    $response->assertSessionHasErrors('schedules.0.close_time');
});

test('walk-in guestbook immediately reflects newly activated Friday schedule without code change', function () {
    // 1. Activate Friday (08:00 - 15:00) in database
    ServiceHour::where('day_of_week', 5)->update([
        'is_active' => true,
        'open_time' => '08:00',
        'close_time' => '15:00',
    ]);

    // 2. Travel to Friday at 10:00 WIB
    $this->travelTo(Carbon::parse('next Friday 10:00:00', 'Asia/Jakarta'));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    presentServiceTeam($service);
    Storage::fake('assignment-letters');
    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Pengunjung Hari Jumat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Merdeka No. 10',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345675555',
        'telepon' => '081234565555',
        'email' => 'tamu@example.com',
        'instansi' => 'Kemdikbud',
        'jabatan' => 'Auditor',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi layanan.',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');
    $this->assertDatabaseHas('visits', [
        'institution_name' => 'Kemdikbud',
        'visitor_position' => 'Auditor',
    ]);
});

test('walk-in guestbook immediately rejects deactivated day without code change', function () {
    // 1. Deactivate Tuesday (day 2) in database
    ServiceHour::where('day_of_week', 2)->update([
        'is_active' => false,
    ]);

    // 2. Travel to Tuesday at 10:00 WIB
    $this->travelTo(Carbon::parse('next Tuesday 10:00:00', 'Asia/Jakarta'));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    Storage::fake('assignment-letters');
    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Pengunjung Hari Selasa',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Bunga No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345672222',
        'telepon' => '081234562222',
        'email' => 'tamu@example.com',
        'instansi' => 'Kemdikbud',
        'jabatan' => 'Staf',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi layanan.',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', 'Layanan kunjungan langsung tidak beroperasi pada hari Selasa.');
});

test('walk-in guestbook rejects submission before open_time with clear Indonesian message', function () {
    // Travel to Monday at 07:15 WIB (open_time is 08:00)
    $this->travelTo(Carbon::parse('next Monday 07:15:00', 'Asia/Jakarta'));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    Storage::fake('assignment-letters');
    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Pengunjung Pagi Buta',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Pagi No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345671111',
        'telepon' => '081234561111',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi Pagi',
        'jabatan' => 'Staf',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi layanan.',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', 'Layanan kunjungan langsung belum dibuka. Jam layanan hari ini: 08:00–16:00 WIB.');
});
