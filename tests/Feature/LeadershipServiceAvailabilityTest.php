<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visitor;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\ServiceAvailabilityService;
use Carbon\Carbon;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
        RolePermissionSeeder::class,
        LeadershipServiceSeeder::class,
    ]);

    $this->availabilityService = app(LeadershipServiceAvailabilityService::class);
    $this->leadershipService = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();

    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $this->frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    $this->secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY);
    $this->staff = User::factory()->create()->assignRole(RoleName::STAFF);

    $this->visitorUser = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::REGISTERED_VISITOR);
    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'email' => $this->visitorUser->email,
        'institution_name' => 'Instansi Pengunjung',
    ]);

    $this->team = Team::factory()->create(['is_active' => true]);
    $this->leadershipService->teams()->attach($this->team->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);
});

test('layanan default belum aktif hari ini', function () {
    expect($this->availabilityService->isActiveToday())->toBeFalse();
    expect($this->availabilityService->isServiceActive())->toBeFalse();
    expect($this->availabilityService->getForDate())->toBeNull();
});

test('admin dapat membuka layanan', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $response = $this->actingAs($this->admin)->post(route('leadership-service.activate'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $availability = $this->availabilityService->getForDate($today);
    expect($availability)->not->toBeNull()
        ->and($availability->status)->toBe('active')
        ->and($availability->opened_by)->toBe($this->admin->id)
        ->and($availability->opened_at)->not->toBeNull();
});

test('fo dapat membuka layanan', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $response = $this->actingAs($this->frontOffice)->post(route('leadership-service.activate'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $availability = $this->availabilityService->getForDate($today);
    expect($availability)->not->toBeNull()
        ->and($availability->status)->toBe('active')
        ->and($availability->opened_by)->toBe($this->frontOffice->id);
});

test('sekretaris dapat membuka layanan', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $response = $this->actingAs($this->secretary)->post(route('leadership-service.activate'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $availability = $this->availabilityService->getForDate($today);
    expect($availability)->not->toBeNull()
        ->and($availability->status)->toBe('active')
        ->and($availability->opened_by)->toBe($this->secretary->id);
});

test('ketiga role dapat menutup layanan', function () {
    $today = now('Asia/Jakarta')->toDateString();

    // 1. Dibuka oleh Admin, ditutup oleh FO
    $this->availabilityService->open($this->admin, $today);
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $responseFoClose = $this->actingAs($this->frontOffice)->post(route('leadership-service.deactivate'), [
        'service_date' => $today,
    ]);
    $responseFoClose->assertSessionHasNoErrors();
    expect($this->availabilityService->isActiveToday())->toBeFalse();
    expect($this->availabilityService->getForDate($today)->closed_by)->toBe($this->frontOffice->id);

    // 2. Dibuka oleh FO, ditutup oleh Sekretaris
    $this->availabilityService->open($this->frontOffice, $today);
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $responseSecClose = $this->actingAs($this->secretary)->post(route('leadership-service.deactivate'), [
        'service_date' => $today,
    ]);
    $responseSecClose->assertSessionHasNoErrors();
    expect($this->availabilityService->isActiveToday())->toBeFalse();
    expect($this->availabilityService->getForDate($today)->closed_by)->toBe($this->secretary->id);

    // 3. Dibuka oleh Sekretaris, ditutup oleh Admin
    $this->availabilityService->open($this->secretary, $today);
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $responseAdminClose = $this->actingAs($this->admin)->post(route('leadership-service.deactivate'), [
        'service_date' => $today,
    ]);
    $responseAdminClose->assertSessionHasNoErrors();
    expect($this->availabilityService->isActiveToday())->toBeFalse();
    expect($this->availabilityService->getForDate($today)->closed_by)->toBe($this->admin->id);
});

test('staff tidak dapat membuka layanan', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $responseStaff = $this->actingAs($this->staff)->post(route('leadership-service.activate'), [
        'service_date' => $today,
    ]);

    $responseStaff->assertForbidden();
    expect($this->availabilityService->isActiveToday())->toBeFalse();

    $responseVisitor = $this->actingAs($this->visitorUser)->post(route('leadership-service.activate'), [
        'service_date' => $today,
    ]);

    $responseVisitor->assertForbidden();
    expect($this->availabilityService->isActiveToday())->toBeFalse();
});

test('visitor ditolak ketika layanan tutup', function () {
    Storage::fake('assignment-letters');

    $this->leadershipService->update(['is_active' => false]);

    $scheduledAt = now('Asia/Jakarta')->next(Carbon::TUESDAY)->setTime(10, 0);

    $response = $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->leadershipService->id,
        'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i'),
        'purpose' => 'Audiensi Pimpinan',
        'description' => 'Membahas urusan kedinasan',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 500, 'application/pdf'),
    ]);

    $response->assertSessionHasErrors(['service_id' => 'Layanan yang dipilih tidak aktif.']);
    expect(Appointment::count())->toBe(0);
});

test('visitor dapat membuat permohonan ketika layanan aktif', function () {
    Storage::fake('assignment-letters');
    $sekpriTeam = Team::where('code', 'SEKPRI')->sole();
    $sekpriStaff = Staff::factory()->create([
        'user_id' => $this->secretary->id,
        'email' => $this->secretary->email,
        'is_active' => true,
    ]);
    $sekpriTeam->staff()->attach($sekpriStaff->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'is_leader' => true,
        'joined_at' => now(),
    ]);

    $today = now('Asia/Jakarta')->toDateString();

    $this->availabilityService->open($this->secretary, $today);
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $scheduledAt = now('Asia/Jakarta')->next(Carbon::TUESDAY)->setTime(10, 0);

    $response = $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->leadershipService->id,
        'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i'),
        'purpose' => 'Audiensi Pimpinan',
        'description' => 'Membahas urusan kedinasan',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 500, 'application/pdf'),
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('appointments.index'));

    expect(Appointment::count())->toBe(1);
    $appointment = Appointment::first();
    expect($appointment->service_id)->toBe($this->leadershipService->id)
        ->and($appointment->leadershipCorrespondence)->not->toBeNull();
});

test('dashboard sekretaris menampilkan status layanan', function () {
    $today = now('Asia/Jakarta')->toDateString();
    $this->availabilityService->open($this->admin, $today);

    $response = $this->actingAs($this->secretary)->get(route('secretary.dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('secretary/dashboard')
        ->has('leadershipServiceAvailability')
        ->where('leadershipServiceAvailability.is_active', true)
        ->where('leadershipServiceAvailability.status', 'active')
        ->where('leadershipServiceAvailability.activated_by', $this->admin->name)
        ->where('leadershipServiceAvailability.can_manage', true)
    );
});

test('dashboard admin dan front office menampilkan widget layanan korespondensi pimpinan', function () {
    $today = now('Asia/Jakarta')->toDateString();
    $this->availabilityService->open($this->secretary, $today);

    // Admin dashboard
    $adminResponse = $this->actingAs($this->admin)->get(route('dashboard'));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->has('leadershipServiceAvailability')
        ->where('leadershipServiceAvailability.is_active', true)
        ->where('leadershipServiceAvailability.activated_by', $this->secretary->name)
    );

    // FO dashboard
    $foResponse = $this->actingAs($this->frontOffice)->get(route('dashboard'));
    $foResponse->assertOk();
    $foResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->has('leadershipServiceAvailability')
        ->where('leadershipServiceAvailability.is_active', true)
        ->where('leadershipServiceAvailability.activated_by', $this->secretary->name)
    );
});

test('unauthorized user cannot see action button', function () {
    $today = now('Asia/Jakarta')->toDateString();
    $this->availabilityService->open($this->admin, $today);

    // Staff dashboard tidak mengirim widget action atau can_manage false
    $staffResponse = $this->actingAs($this->staff)->get(route('dashboard'));
    $staffResponse->assertOk();
    $staffResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->where('leadership_service', null)
        ->where('leadershipServiceAvailability', null)
    );
});

test('admin can open leadership service', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $response = $this->actingAs($this->admin)->post(route('leadership-service.open'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeTrue();
});

test('front office can open leadership service', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $response = $this->actingAs($this->frontOffice)->post(route('leadership-service.open'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeTrue();
});

test('secretary can open leadership service', function () {
    $today = now('Asia/Jakarta')->toDateString();

    $response = $this->actingAs($this->secretary)->post(route('leadership-service.open'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeTrue();
});

test('authorized user can close service', function () {
    $today = now('Asia/Jakarta')->toDateString();
    $this->availabilityService->open($this->secretary, $today);
    expect($this->availabilityService->isActiveToday())->toBeTrue();

    $response = $this->actingAs($this->frontOffice)->post(route('leadership-service.close'), [
        'service_date' => $today,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();
    expect($this->availabilityService->isActiveToday())->toBeFalse();
});

test('walk-in guestbook menolak permohonan jika layanan korespondensi pimpinan belum dibuka hari ini', function () {
    $response = $this->post(route('guestbook.store'), [
        'nama_lengkap' => 'Tamu Walkin',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jalan Merdeka No 1',
        'jenis_identitas' => 'KTP',
        'nomor_identitas' => '3201010101010001',
        'telepon' => '081234567890',
        'email' => 'tamu@example.com',
        'instansi' => 'Instansi Tamu',
        'jabatan' => 'Staff',
        'layanan_id' => $this->leadershipService->id,
        'catatan' => 'Urusan surat penting',
    ]);

    $response->assertSessionHasErrors(['layanan_id' => 'Layanan Korespondensi Pimpinan belum dibuka hari ini.']);
});

test('leadership service active appears on direct visit', function () {
    $this->availabilityService->open($this->admin);

    $response = $this->get(route('guestbook.create'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/guestbook')
        ->where('services', fn ($services) => collect($services)->contains('id', $this->leadershipService->id))
    );

    $visitorResponse = $this->actingAs($this->visitorUser)->get(route('appointments.visitor.create'));
    $visitorResponse->assertOk();
    $visitorResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/create')
        ->where('services', fn ($services) => collect($services)->contains('id', $this->leadershipService->id))
    );
});

test('leadership service inactive hidden from walkin visitor but available for appointment', function () {
    expect($this->availabilityService->isActiveToday())->toBeFalse();

    $response = $this->get(route('guestbook.create'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/guestbook')
        ->where('services', fn ($services) => ! collect($services)->contains('id', $this->leadershipService->id))
    );

    $visitorResponse = $this->actingAs($this->visitorUser)->get(route('appointments.visitor.create'));
    $visitorResponse->assertOk();
    $visitorResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/create')
        ->where('services', fn ($services) => collect($services)->contains('id', $this->leadershipService->id))
    );
});

test('leadership service does not require team attendance', function () {
    $serviceAvailability = app(ServiceAvailabilityService::class);

    // No team attendance exists
    expect(TeamAttendance::where('team_id', $this->team->id)->exists())->toBeFalse();

    // When closed, leadership service is not available
    expect($serviceAvailability->getAvailableServices()->pluck('id'))->not->toContain($this->leadershipService->id);

    // When opened by secretary, it is available without team attendance
    $this->availabilityService->open($this->secretary);
    expect($serviceAvailability->getAvailableServices()->pluck('id'))->toContain($this->leadershipService->id);
});

test('normal service still requires attendance', function () {
    $serviceAvailability = app(ServiceAvailabilityService::class);

    $normalService = Service::factory()->create([
        'name' => 'Layanan Konsultasi Publik',
        'code' => 'KONSULTASI-PUBLIK',
        'is_active' => true,
    ]);
    $normalTeam = Team::factory()->create(['is_active' => true]);
    $normalService->teams()->attach($normalTeam->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);

    // Normal service has no attendance yet
    expect($serviceAvailability->getAvailableServices()->pluck('id'))->not->toContain($normalService->id);

    // Record attendance present for normal team
    TeamAttendance::factory()->create([
        'team_id' => $normalTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
        'recorded_by' => $this->admin->id,
        'recorded_at' => now(),
    ]);

    // Now normal service is available
    expect($serviceAvailability->getAvailableServices()->pluck('id'))->toContain($normalService->id);
});

test('leadership service auto provisions if missing from database when active', function () {
    // Delete leadership service completely to simulate staging database
    Service::where('code', 'KORESPONDENSI-PIMPINAN')->forceDelete();
    expect(Service::where('code', 'KORESPONDENSI-PIMPINAN')->exists())->toBeFalse();

    // Admin opens leadership service
    $this->availabilityService->open($this->admin);

    $serviceAvailability = app(ServiceAvailabilityService::class);
    $services = $serviceAvailability->getAvailableServices();

    // It automatically provisioned and is available
    $leadership = $services->first(fn ($s) => $s->code === 'KORESPONDENSI-PIMPINAN');
    expect($leadership)->not->toBeNull();
    expect($leadership->name)->toBe('Korespondensi Pimpinan');

    // Appears on public guestbook (Kunjungan Langsung)
    $response = $this->get(route('guestbook.create'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/guestbook')
        ->where('services', fn ($items) => collect($items)->contains('code', 'KORESPONDENSI-PIMPINAN'))
    );
});

test('leadership service seeding and provisioning is idempotent without duplicates', function () {
    // Run seeder multiple times
    $seeder = new LeadershipServiceSeeder;
    $seeder->run();
    $seeder->run();
    $this->availabilityService->ensureMasterService();

    $count = Service::where('code', 'KORESPONDENSI-PIMPINAN')->count();
    expect($count)->toBe(1);
});
