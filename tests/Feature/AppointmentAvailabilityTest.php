<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\PublicGuestbookService;
use App\Services\RbacService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    // Ensure Monday-Thursday are active 08:00-16:00, Friday-Sunday inactive
    ServiceHour::query()->updateOrCreate(['day_of_week' => 1], ['day_name' => 'Senin', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    ServiceHour::query()->updateOrCreate(['day_of_week' => 2], ['day_name' => 'Selasa', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    ServiceHour::query()->updateOrCreate(['day_of_week' => 3], ['day_name' => 'Rabu', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    ServiceHour::query()->updateOrCreate(['day_of_week' => 4], ['day_name' => 'Kamis', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    ServiceHour::query()->updateOrCreate(['day_of_week' => 5], ['day_name' => 'Jumat', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00']);
    ServiceHour::query()->updateOrCreate(['day_of_week' => 6], ['day_name' => 'Sabtu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00']);
    ServiceHour::query()->updateOrCreate(['day_of_week' => 7], ['day_name' => 'Minggu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00']);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('1. create appointment malam hari untuk besok pagi succeeds', function () {
    Storage::fake('assignment-letters');

    // Current time: Monday at 21:00 WIB (kantor sudah tutup)
    Carbon::setTestNow(Carbon::parse('2026-04-06 21:00:00', 'Asia/Jakarta'));

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);

    // Target appointment: Tuesday at 10:00 WIB
    $scheduledAt = '2026-04-07 10:00';

    $response = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => $scheduledAt,
        'purpose' => 'Konsultasi Layanan',
        'description' => 'Membahas pengajuan dokumen',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 300, 'application/pdf'),
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('appointments.index'));

    expect(Appointment::count())->toBe(1);
    $appointment = Appointment::first();
    expect($appointment->visitor_id)->toBe($visitor->id)
        ->and($appointment->service_id)->toBe($service->id)
        ->and($appointment->status)->toBe('Pending');
});

test('2. create appointment pada tanggal libur ditolak mengikuti business rule existing', function () {
    Storage::fake('assignment-letters');

    // Monday afternoon
    Carbon::setTestNow(Carbon::parse('2026-04-06 14:00:00', 'Asia/Jakarta'));

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);

    // Target: Friday (hari libur/non-aktif)
    $responseFriday = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-10 10:00',
        'purpose' => 'Konsultasi Libur',
        'letter' => UploadedFile::fake()->create('surat.pdf', 300, 'application/pdf'),
    ]);

    $responseFriday->assertSessionHasErrors(['scheduled_at' => 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.']);

    // Target: Inactive operational day (Rabu dinonaktifkan)
    ServiceHour::query()->where('day_of_week', 3)->update(['is_active' => false]);

    $responseWednesday = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-08 10:00',
        'purpose' => 'Konsultasi Hari Libur',
        'letter' => UploadedFile::fake()->create('surat.pdf', 300, 'application/pdf'),
    ]);

    $responseWednesday->assertSessionHasErrors(['scheduled_at' => 'Layanan tidak beroperasi pada hari Rabu.']);
    expect(Appointment::count())->toBe(0);
});

test('3. walk-in tetap ditolak ketika layanan tutup', function () {
    // Current time: Monday at 18:30 WIB (kantor tutup pukul 16:00 WIB)
    $nowWib = Carbon::parse('2026-04-06 18:30:00', 'Asia/Jakarta');
    Carbon::setTestNow($nowWib);

    $service = Service::factory()->create(['is_active' => true]);

    $guestbookService = app(PublicGuestbookService::class);

    expect(fn () => $guestbookService->registerWalkIn(
        [
            'name' => 'Tamu Walk-in',
            'identification_type' => 'KTP',
            'identification_number' => '3201010101010001',
            'phone' => '081234567890',
            'email' => 'walkin@example.com',
            'institution' => 'Instansi Walk-in',
            'position' => 'Staff',
            'service_id' => $service->id,
            'purpose' => 'Urusan mendesak',
        ],
        null,
        $nowWib
    ))->toThrow(InvalidArgumentException::class, 'Layanan kunjungan langsung untuk hari ini sudah ditutup');
});

test('4. appointment conflict tetap ditolak', function () {
    Storage::fake('assignment-letters');

    Carbon::setTestNow(Carbon::parse('2026-04-06 09:00:00', 'Asia/Jakarta'));

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);

    $scheduledAt = '2026-04-07 10:00';

    // First booking succeeds
    $firstResponse = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => $scheduledAt,
        'purpose' => 'Janji Pertama',
        'letter' => UploadedFile::fake()->create('surat1.pdf', 300, 'application/pdf'),
    ]);
    $firstResponse->assertSessionHasNoErrors();
    $firstResponse->assertRedirect(route('appointments.index'));
    expect(Appointment::count())->toBe(1);

    // Second booking at the EXACT SAME time for same visitor fails
    $secondResponse = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => $scheduledAt,
        'purpose' => 'Janji Duplikat',
        'letter' => UploadedFile::fake()->create('surat2.pdf', 300, 'application/pdf'),
    ]);
    $secondResponse->assertSessionHasErrors(['scheduled_at' => 'Waktu pertemuan yang dipilih bertabrakan dengan jadwal janji temu lain.']);
    expect(Appointment::count())->toBe(1);

    // Staff double-booking conflict test
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $visitor2 = Visitor::factory()->create();
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    // Assign staff to an appointment
    Appointment::create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-08 14:00',
        'status' => 'Pending',
    ]);

    // Front office attempts to book another appointment with same staff at same time
    $conflictResponse = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor2->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-08 14:00',
        'purpose' => 'Janji Staf Tabrakan',
        'letter' => UploadedFile::fake()->create('surat3.pdf', 300, 'application/pdf'),
    ]);
    $conflictResponse->assertSessionHasErrors(['scheduled_at' => 'Waktu pertemuan yang dipilih bertabrakan dengan jadwal janji temu lain.']);
});
