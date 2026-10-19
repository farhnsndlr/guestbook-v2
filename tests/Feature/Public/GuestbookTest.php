<?php

use App\Enums\StaffAttendanceStatus;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    $this->withHeader('Idempotency-Key', (string) Str::uuid());
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
    Storage::fake('assignment-letters');
    // Freeze time to business hours on a Monday (10:00 WIB) so tests pass regardless of execution time
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
});

function guestbookPresentTeam(Service $service): void
{
    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);
}

function guestbookPdf(): UploadedFile
{
    return UploadedFile::fake()->create('surat_tugas.pdf', 1024, 'application/pdf');
}

afterEach(function () {
    $this->travelBack();
});

test('guest can access guestbook form without login', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $response = $this->get(route('guestbook.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/guestbook')
        ->has('services')
        ->missing('staff')
        ->has('identificationTypes'),
    );
});

test('guest can submit public walk-in guestbook form and create visitor and visit', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    guestbookPresentTeam($service);
    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Ahmad Dahlan',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Jenderal Sudirman No. 12, Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670001',
        'telepon' => '081234567890',
        'email' => 'ahmad@example.com',
        'instansi' => 'Universitas Indonesia',
        'jabatan' => 'Dosen',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi usulan beasiswa.',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');
    $response->assertSessionHas('guestbookVisit', fn (array $queue) => $queue['queue_number'] === null && $queue['ticket_number'] === null && isset($queue['registration_reference'])
        && $queue['service_name'] === $service->name
        && ! array_key_exists('staff_name', $queue));

    // Verify Visitor created
    $this->assertDatabaseHas('visitors', [
        'name' => 'Ahmad Dahlan',
        'gender' => 'L',
        'address' => 'Jl. Jenderal Sudirman No. 12, Jakarta',
        'identification_type' => 'NIK',
        'identification_number' => '3171012345670001',
        'phone' => '081234567890',
        'email' => 'ahmad@example.com',
        'is_active' => true,
    ]);

    $visitor = Visitor::where('identification_number', '3171012345670001')->firstOrFail();

    // Verify Visit created
    $this->assertDatabaseHas('visits', [
        'visitor_id' => $visitor->id,
        'appointment_id' => null,
        'staff_id' => null,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'institution_name' => 'Universitas Indonesia',
        'visitor_position' => 'Dosen',
        'notes' => 'Konsultasi usulan beasiswa.',
    ]);

    $visit = Visit::where('visitor_id', $visitor->id)->firstOrFail();
    expect($visit->visitor->id)->toBe($visitor->id);
    expect($visit->staff)->toBeNull();
    expect($visit->service->id)->toBe($service->id);
    expect($visit->appointment_id)->toBeNull();
    expect($visit->queue_number)->toBeNull();
});

test('guest can submit public walk-in guestbook without purpose', function () {
    $service = Service::factory()->create(['is_active' => true]);
    guestbookPresentTeam($service);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Tanpa Keperluan',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670088',
        'telepon' => '081234567888',
        'email' => 'tanpa-keperluan@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Staf',
        'layanan_id' => $service->id,
        'catatan' => '',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHasNoErrors();
    $this->assertDatabaseHas('visits', [
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'notes' => null,
    ]);
});

test('existing visitor is updated instead of duplicated on matching identity number', function () {
    $service = Service::factory()->create(['is_active' => true]);
    guestbookPresentTeam($service);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $existingVisitor = Visitor::factory()->create([
        'name' => 'Nama Lama',
        'identification_type' => 'NIK',
        'identification_number' => '3171012345670001',
        'phone' => '0811111111',
    ]);

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Nama Baru',
        'jenis_kelamin' => 'P',
        'alamat' => 'Alamat Baru',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670001',
        'telepon' => '0822222222',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi Baru',
        'jabatan' => 'Staf',
        'layanan_id' => $service->id,
        'catatan' => 'Keperluan memperbarui data pengunjung.',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));

    expect(Visitor::where('identification_number', '3171012345670001')->count())->toBe(1);

    $existingVisitor->refresh();
    expect($existingVisitor->name)->toBe('Nama Baru');
    expect($existingVisitor->gender)->toBe('P');
    expect($existingVisitor->address)->toBe('Alamat Baru');
    expect($existingVisitor->phone)->toBe('0822222222');
});

test('public guestbook rejects manipulated staff assignment', function () {
    $serviceA = Service::factory()->create(['is_active' => true]);
    $serviceB = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($serviceA->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Budi Santoso',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Test No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670099',
        'telepon' => '081234567890',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi Test',
        'jabatan' => 'Jabatan Test',
        'layanan_id' => $serviceB->id,
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi layanan.',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHasErrors('pegawai_id');

    $this->assertDatabaseMissing('visits', [
        'institution_name' => 'Instansi Test',
    ]);
});

test('public guestbook validates required fields', function () {
    $response = $this->post(route('guestbook.store'), []);

    $response->assertSessionHasErrors([
        'nama_lengkap' => 'Nama lengkap wajib diisi.',
        'jenis_kelamin' => 'Jenis kelamin wajib dipilih.',
        'alamat' => 'Alamat tempat tinggal wajib diisi.',
        'jenis_identitas' => 'Jenis identitas wajib dipilih.',
        'nomor_identitas' => 'Nomor identitas wajib diisi.',
        'telepon' => 'Nomor telepon wajib diisi.',
        'email' => 'Alamat email wajib diisi.',
        'instansi' => 'Nama instansi wajib diisi.',
        'jabatan' => 'Jabatan wajib diisi.',
        'layanan_id' => 'Layanan wajib dipilih.',
        'surat_tugas' => 'Surat tugas wajib diunggah.',
    ]);
});

test('public guestbook never sends staff options and rejects assignment fields', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $otherService = Service::factory()->create(['is_active' => true]);
    $present = Staff::factory()->create(['is_active' => true]);
    $absent = Staff::factory()->create(['is_active' => true]);
    $unrecorded = Staff::factory()->create(['is_active' => true]);
    $wrongService = Staff::factory()->create(['is_active' => true]);
    $inactive = Staff::factory()->create(['is_active' => false]);
    $present->services()->attach($service);
    $absent->services()->attach($service);
    $unrecorded->services()->attach($service);
    $wrongService->services()->attach($otherService);
    $inactive->services()->attach($service);

    foreach ([[$present, StaffAttendanceStatus::Present], [$absent, StaffAttendanceStatus::Absent], [$wrongService, StaffAttendanceStatus::Present], [$inactive, StaffAttendanceStatus::Present]] as [$staff, $status]) {
        StaffAttendance::factory()->create([
            'staff_id' => $staff->id,
            'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(),
            'status' => $status,
        ]);
    }

    $this->get(route('guestbook.create'))->assertInertia(fn (Assert $page) => $page
        ->missing('staff')
    );

    foreach ([$absent, $unrecorded, $wrongService, $inactive] as $unavailable) {
        $payload = [
            'nama_lengkap' => 'Pengunjung Manipulasi',
            'jenis_kelamin' => 'L',
            'alamat' => 'Jl. Test',
            'jenis_identitas' => 'NIK',
            'nomor_identitas' => fake()->unique()->numerify('################'),
            'telepon' => '081234567890',
            'email' => 'tamu@example.com',
            'instansi' => 'Instansi',
            'jabatan' => 'Staf',
            'layanan_id' => $service->id,
            'pegawai_id' => $unavailable->id,
            'catatan' => 'Konsultasi layanan.',
        ];

        $this->post(route('guestbook.store'), $payload)
            ->assertSessionHasErrors('pegawai_id');
    }
});

test('walk-in continues without selecting staff', function () {
    $service = Service::factory()->create(['is_active' => true]);
    guestbookPresentTeam($service);

    $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Pengunjung Front Office',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Test',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345675550',
        'telepon' => '081234567890',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Staf',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi melalui Front Office.',
        'surat_tugas' => guestbookPdf(),
    ])->assertSessionHasNoErrors();

    expect(Visit::sole()->staff_id)->toBeNull();
});

test('invalid identity type is rejected', function () {
    $response = $this->post(route('guestbook.store'), [
        'jenis_identitas' => 'SIM', // SIM not in IdentificationType
    ]);

    $response->assertSessionHasErrors('jenis_identitas');
});

test('invalid email is rejected', function () {
    $response = $this->post(route('guestbook.store'), [
        'email' => 'bukan-email',
    ]);

    $response->assertSessionHasErrors([
        'email' => 'Format alamat email tidak valid.',
    ]);
});

test('pdf assignment letter upload succeeds', function () {
    $service = Service::factory()->create(['is_active' => true]);
    guestbookPresentTeam($service);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $file = UploadedFile::fake()->create('surat_tugas.pdf', 1024, 'application/pdf');

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Dewi Sartika',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Merdeka No. 45',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670005',
        'telepon' => '081299998888',
        'email' => 'tamu@example.com',
        'instansi' => 'Institut Teknologi Bandung',
        'jabatan' => 'Peneliti',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi penelitian.',
        'surat_tugas' => $file,
    ]);

    $response->assertRedirect(route('guestbook.create'));

    $visitor = Visitor::where('identification_number', '3171012345670005')->firstOrFail();
    $visit = Visit::where('visitor_id', $visitor->id)->firstOrFail();

    expect($visit->assignmentLetter)->not->toBeNull();
    expect($visit->assignmentLetter->file_name)->toBe('surat_tugas.pdf');
    Storage::disk('assignment-letters')->assertExists($visit->assignmentLetter->file_path);
});

test('non-pdf assignment letter is rejected', function () {
    $file = UploadedFile::fake()->create('dokumen.docx', 500, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

    $response = $this->post(route('guestbook.store'), [
        'surat_tugas' => $file,
    ]);

    $response->assertSessionHasErrors([
        'surat_tugas' => 'Surat tugas harus berformat PDF.',
    ]);
});

test('missing assignment letter is rejected with indonesian message', function () {
    $response = $this->post(route('guestbook.store'), []);

    $response->assertSessionHasErrors([
        'surat_tugas' => 'Surat tugas wajib diunggah.',
    ]);
});

test('assignment letter above 10MB is rejected', function () {
    $file = UploadedFile::fake()->create('surat_besar.pdf', 11000, 'application/pdf');

    $response = $this->post(route('guestbook.store'), [
        'surat_tugas' => $file,
    ]);

    $response->assertSessionHasErrors('surat_tugas');
});

test('authenticated visitors resource remains protected from guests', function () {
    $this->get(route('visitors.index'))->assertRedirect(route('login'));
    $this->get(route('visitors.create'))->assertRedirect(route('login'));
    $this->post(route('visitors.store'), [])->assertRedirect(route('login'));
});

test('walk-in registration after 16:00 is rejected', function () {
    // Travel to Monday 16:30:00 WIB
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(16, 30, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Terlambat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Sore Hari No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345679999',
        'telepon' => '081234567899',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi layanan.',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', 'Layanan kunjungan langsung untuk hari ini sudah ditutup (pukul 16:00 WIB).');
});

test('walk-in registration on friday saturday or sunday is rejected', function () {
    // Travel to Friday 10:00:00 WIB
    $this->travelTo(now()->next('Friday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Hari Jumat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Libur No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345679988',
        'telepon' => '081234567888',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi layanan.',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', 'Layanan kunjungan langsung tidak beroperasi pada hari Jumat.');
});

test('walk-in registration on monday to thursday before 16:00 is allowed', function () {
    // Travel to Thursday 16:00:00 WIB
    $this->travelTo(now()->next('Thursday')->setTimezone('Asia/Jakarta')->setTime(16, 0, 0));

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    guestbookPresentTeam($service);
    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Tepat Waktu',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Tepat No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345677777',
        'telepon' => '081234567777',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi layanan.',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');
});

test('walk-in guestbook preserves leading zero on NIK or NUPTK', function () {
    $service = Service::factory()->create(['is_active' => true]);
    guestbookPresentTeam($service);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Pengunjung Nol Depan',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Anggrek No. 5',
        'jenis_identitas' => 'NUPTK',
        'nomor_identitas' => '0123456789012345',
        'telepon' => '081234560000',
        'email' => 'tamu@example.com',
        'instansi' => 'Kemdikbud',
        'jabatan' => 'Guru',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi data guru.',
        'surat_tugas' => guestbookPdf(),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('visitors', [
        'name' => 'Pengunjung Nol Depan',
        'identification_type' => 'NUPTK',
        'identification_number' => '0123456789012345',
    ]);
});
