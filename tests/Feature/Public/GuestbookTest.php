<?php

use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
    Storage::fake('assignment-letters');
    // Freeze time to business hours on a Monday (10:00 WIB) so tests pass regardless of execution time
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
});

afterEach(function () {
    $this->travelBack();
});

test('guest can access guestbook form without login', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $response = $this->get(route('guestbook.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/guestbook')
        ->has('services')
        ->has('staff')
        ->has('identificationTypes'),
    );
});

test('guest can submit public walk-in guestbook form and create visitor and visit', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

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
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi usulan beasiswa.',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');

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
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'institution_name' => 'Universitas Indonesia',
        'visitor_position' => 'Dosen',
        'notes' => 'Konsultasi usulan beasiswa.',
    ]);

    $visit = Visit::where('visitor_id', $visitor->id)->firstOrFail();
    expect($visit->visitor->id)->toBe($visitor->id);
    expect($visit->staff->id)->toBe($staff->id);
    expect($visit->service->id)->toBe($service->id);
    expect($visit->appointment_id)->toBeNull();
});

test('existing visitor is updated instead of duplicated on matching identity number', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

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
        'instansi' => 'Instansi Baru',
        'jabatan' => 'Staf',
        'layanan_id' => $service->id,
        'pegawai_id' => $staff->id,
        'catatan' => 'Keperluan memperbarui data pengunjung.',
    ]);

    $response->assertRedirect(route('guestbook.create'));

    expect(Visitor::where('identification_number', '3171012345670001')->count())->toBe(1);

    $existingVisitor->refresh();
    expect($existingVisitor->name)->toBe('Nama Baru');
    expect($existingVisitor->gender)->toBe('P');
    expect($existingVisitor->address)->toBe('Alamat Baru');
    expect($existingVisitor->phone)->toBe('0822222222');
});

test('staff-service mismatch is rejected', function () {
    $serviceA = Service::factory()->create(['is_active' => true]);
    $serviceB = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($serviceA->id);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Budi Santoso',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Test No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670099',
        'telepon' => '081234567890',
        'instansi' => 'Instansi Test',
        'jabatan' => 'Jabatan Test',
        'layanan_id' => $serviceB->id, // Staff does not provide serviceB
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi layanan.',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error', 'Pegawai tidak menangani layanan yang dipilih.');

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
        'instansi' => 'Nama instansi wajib diisi.',
        'jabatan' => 'Jabatan wajib diisi.',
        'layanan_id' => 'Layanan wajib dipilih.',
        'pegawai_id' => 'Pegawai yang dituju wajib dipilih.',
        'catatan' => 'Keperluan wajib diisi.',
    ]);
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

    $response->assertSessionHasErrors('email');
});

test('pdf assignment letter upload succeeds', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $file = UploadedFile::fake()->create('surat_tugas.pdf', 1024, 'application/pdf');

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Dewi Sartika',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Merdeka No. 45',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670005',
        'telepon' => '081299998888',
        'instansi' => 'Institut Teknologi Bandung',
        'jabatan' => 'Peneliti',
        'layanan_id' => $service->id,
        'pegawai_id' => $staff->id,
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

    $response->assertSessionHasErrors('surat_tugas');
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

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Terlambat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Sore Hari No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345679999',
        'telepon' => '081234567899',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi layanan.',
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

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Hari Jumat',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Libur No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345679988',
        'telepon' => '081234567888',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi layanan.',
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

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Tepat Waktu',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Tepat No. 1',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345677777',
        'telepon' => '081234567777',
        'instansi' => 'Instansi',
        'jabatan' => 'Jabatan',
        'layanan_id' => $service->id,
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi layanan.',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');
});

test('walk-in guestbook preserves leading zero on NIK or NUPTK', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Pengunjung Nol Depan',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Anggrek No. 5',
        'jenis_identitas' => 'NUPTK',
        'nomor_identitas' => '0123456789012345',
        'telepon' => '081234560000',
        'instansi' => 'Kemdikbud',
        'jabatan' => 'Guru',
        'layanan_id' => $service->id,
        'pegawai_id' => $staff->id,
        'catatan' => 'Konsultasi data guru.',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('visitors', [
        'name' => 'Pengunjung Nol Depan',
        'identification_type' => 'NUPTK',
        'identification_number' => '0123456789012345',
    ]);
});
