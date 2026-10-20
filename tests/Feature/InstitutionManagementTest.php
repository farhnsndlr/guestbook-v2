<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Appointment;
use App\Models\Institution;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\InstitutionService;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
    Storage::fake('assignment-letters');

    // Freeze time to business hours on a Monday (10:00 WIB)
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
});

afterEach(function () {
    $this->travelBack();
});

function setupGuestbookDuty(Service $service): Staff
{
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => StaffAttendanceStatus::Present,
    ]);

    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create([
        'team_id' => $team->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    return $staff;
}

// Kriteria 1: Field menampilkan daftar instansi yang tersimpan
test('1. guestbook form displays stored institutions in props', function () {
    Institution::factory()->create(['name' => 'Kementerian Keuangan']);
    Institution::factory()->create(['name' => 'Badan Riset dan Inovasi Nasional']);
    Institution::factory()->create(['name' => 'Universitas Indonesia']);

    $service = Service::factory()->create(['is_active' => true]);
    setupGuestbookDuty($service);

    $response = $this->get(route('guestbook.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/guestbook')
        ->has('institutions')
        ->where('institutions', fn ($list) => collect($list)->pluck('name')->contains('Kementerian Keuangan')
            && collect($list)->pluck('name')->contains('Universitas Indonesia')
        )
    );
});

// Kriteria 2: Pencarian menemukan hasil yang benar tanpa terpengaruh kapitalisasi input
test('2. institution search finds correct results case-insensitively', function () {
    Institution::factory()->create(['name' => 'Universitas Indonesia']);

    $queries = [
        'universitas indonesia',
        'UNIVERSITAS INDONESIA',
        'uNiVeRsItAs InDoNeSiA',
    ];

    foreach ($queries as $query) {
        $response = $this->getJson(route('guestbook.institutions.index', ['q' => $query]));
        $response->assertOk();
        $data = $response->json();

        expect($data)->not->toBeEmpty()
            ->and($data[0]['name'])->toBe('Universitas Indonesia');
    }
});

// Kriteria 3: Hasil pencarian mengutamakan cocok persis, lalu diawali kata kunci, lalu mengandung kata kunci
test('3. institution search ranks exact match first, then prefix, then substring', function () {
    Institution::factory()->create(['name' => 'Kementerian Komunikasi dan Informatika']); // Substring
    Institution::factory()->create(['name' => 'Komunikasi Digital Nusantara']); // Prefix
    Institution::factory()->create(['name' => 'Komunikasi']); // Exact

    $service = app(InstitutionService::class);
    $results = $service->search('komunikasi')->pluck('name')->values()->all();

    expect($results[0])->toBe('Komunikasi')
        ->and($results[1])->toBe('Komunikasi Digital Nusantara')
        ->and($results[2])->toBe('Kementerian Komunikasi dan Informatika');
});

// Kriteria 4: Pencarian menangani spasi berlebih dengan benar
test('4. institution search handles excessive whitespace correctly', function () {
    Institution::factory()->create(['name' => 'Institut Teknologi Bandung']);

    $response = $this->getJson(route('guestbook.institutions.index', [
        'q' => "   Institut \u{00A0}  Teknologi    Bandung   ",
    ]));

    $response->assertOk();
    $data = $response->json();

    expect($data)->not->toBeEmpty()
        ->and($data[0]['name'])->toBe('Institut Teknologi Bandung')
        ->and(array_keys($data[0]))->toEqualCanonicalizing(['id', 'name']);
});

// Kriteria 5: Pengguna dapat memilih salah satu instansi dari daftar
test('5. user can retrieve and select an institution from the list', function () {
    $item = Institution::factory()->create(['name' => 'Kementerian Sekretariat Negara']);

    $response = $this->getJson(route('guestbook.institutions.index', ['q' => 'Sekretariat']));

    $response->assertOk();
    $data = $response->json();

    expect(collect($data)->pluck('id'))->toContain($item->id)
        ->and(collect($data)->pluck('name'))->toContain('Kementerian Sekretariat Negara');
});

// Kriteria 6: Instansi baru dapat ditambahkan melalui modal dan langsung terpilih di form
test('6. new institution can be created via guestbook dialog endpoint', function () {
    $response = $this->postJson(route('guestbook.institutions.store'), [
        'name' => 'Universitas Airlangga',
    ]);

    $response->assertStatus(201);
    $response->assertJson([
        'name' => 'Universitas Airlangga',
        'was_created' => true,
    ]);

    $this->assertDatabaseHas('institutions', [
        'name' => 'Universitas Airlangga',
        'normalized_name' => 'universitas airlangga',
    ]);
});

// Kriteria 7: Nama instansi kosong ditolak dengan pesan yang sesuai
test('7. empty or whitespace-only institution name is rejected', function () {
    $responseEmpty = $this->postJson(route('guestbook.institutions.store'), [
        'name' => '',
    ]);

    $responseEmpty->assertStatus(422)
        ->assertJsonValidationErrors(['name']);

    $responseWhitespace = $this->postJson(route('guestbook.institutions.store'), [
        'name' => '     ',
    ]);

    $responseWhitespace->assertStatus(422)
        ->assertJsonValidationErrors(['name']);

    $responseTooLong = $this->postJson(route('guestbook.institutions.store'), [
        'name' => str_repeat('A', 256),
    ]);

    $responseTooLong->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

// Kriteria 8: Nama instansi duplikat ditolak atau diarahkan ke record yang ada tanpa membedakan kapitalisasi
test('8. duplicate institution is redirected or rejected case-insensitively', function () {
    $existing = Institution::factory()->create(['name' => 'Universitas Gadjah Mada']);

    // Public endpoint rejects duplicate case-insensitively
    $response = $this->postJson(route('guestbook.institutions.store'), [
        'name' => '  UNIVERSITAS GADJAH MADA  ',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['name']);

    expect(Institution::where('normalized_name', 'universitas gadjah mada')->count())->toBe(1);

    // Master API endpoint validates against duplicates
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    $masterResponse = $this->actingAs($admin)->postJson(route('institutions.store'), [
        'name' => 'universitas gadjah mada',
    ]);

    $masterResponse->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

// Kriteria 9: Penambahan bersamaan dengan nama yang sama tidak menghasilkan record ganda di database
test('9. concurrent creation handles race conditions and prevents duplicate records', function () {
    $service = app(InstitutionService::class);

    // Baseline deduplication
    $res1 = $service->createOrFind('Institut Pertanian Bogor');
    $res2 = $service->createOrFind('  INSTITUT   PERTANIAN   BOGOR  ');

    expect($res1['institution']->id)->toBe($res2['institution']->id)
        ->and(Institution::where('normalized_name', 'institut pertanian bogor')->count())->toBe(1);

    // Simulated race condition: rival process inserts after where() check but before insert()
    $raceTriggered = false;
    Institution::creating(function ($model) use (&$raceTriggered) {
        if ($model->name === 'Universitas Hasanuddin' && ! $raceTriggered) {
            $raceTriggered = true;
            DB::table('institutions')->insert([
                'id' => (string) Str::uuid(),
                'name' => 'Universitas Hasanuddin',
                'normalized_name' => 'universitas hasanuddin',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    $resRace = $service->createOrFind('Universitas Hasanuddin');

    expect($resRace['was_created'])->toBeFalse()
        ->and($resRace['institution']->name)->toBe('Universitas Hasanuddin')
        ->and(Institution::where('normalized_name', 'universitas hasanuddin')->count())->toBe(1);
});

// Kriteria 10: Pengguna tanpa authorization yang sesuai tidak dapat menambahkan instansi melalui API
test('10. unauthorized users cannot add institutions via master data API', function () {
    // Guest is redirected to login or unauthorized
    $guestResponse = $this->postJson(route('institutions.store'), [
        'name' => 'Lembaga Ilmu Pengetahuan',
    ]);
    $guestResponse->assertUnauthorized();

    // Regular visitor user gets 403 Forbidden
    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorResponse = $this->actingAs($visitorUser)->postJson(route('institutions.store'), [
        'name' => 'Lembaga Ilmu Pengetahuan',
    ]);
    $visitorResponse->assertForbidden();

    // Administrator is authorized
    $adminUser = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $adminResponse = $this->actingAs($adminUser)->postJson(route('institutions.store'), [
        'name' => 'Lembaga Administrasi Negara',
    ]);
    $adminResponse->assertStatus(201);
});

// Kriteria 11: Pengiriman form guestbook yang valid tetap berhasil menyimpan data kunjungan
test('11. valid guestbook submission stores visit and registers institution', function () {
    $service = Service::factory()->create(['is_active' => true]);
    setupGuestbookDuty($service);

    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Budi Santoso',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Thamrin No. 10, Jakarta Pusat',
        'telepon' => '081234567890',
        'email' => 'budi@example.com',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670001',
        'instansi' => 'PT Pembangunan Perumahan',
        'jabatan' => 'Manajer Operasional',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi proyek perumahan',
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('guestbookVisit');

    $this->assertDatabaseHas('visits', [
        'institution_name' => 'PT Pembangunan Perumahan',
        'visitor_position' => 'Manajer Operasional',
    ]);

    $this->assertDatabaseHas('visitors', [
        'name' => 'Budi Santoso',
        'institution_name' => 'PT Pembangunan Perumahan',
    ]);

    $this->assertDatabaseHas('institutions', [
        'name' => 'PT Pembangunan Perumahan',
        'normalized_name' => 'pt pembangunan perumahan',
    ]);
});

// Kriteria 12: Riwayat kunjungan dan appointment yang menggunakan nama instansi historis tetap tampil utuh
test('12. historical visits and appointments retain their institution names intact', function () {
    $visitor = Visitor::factory()->create([
        'institution_name' => 'PT Data Historis 1990',
    ]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'institution_name' => 'PT Data Historis 1990',
    ]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
    ]);

    expect($visit->fresh()->institution_name)->toBe('PT Data Historis 1990')
        ->and($visitor->fresh()->institution_name)->toBe('PT Data Historis 1990')
        ->and($appointment->fresh()->visitor->institution_name)->toBe('PT Data Historis 1990');
});
