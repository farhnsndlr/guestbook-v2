<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visitor;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\MeetingAssignmentService;
use App\Services\PublicGuestbookService;
use App\Services\RbacService;
use App\Services\ServiceOwnershipService;
use Carbon\Carbon;
use Database\Seeders\ProductionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Model::shouldBeStrict(true);
    app(RbacService::class)->syncRolesAndPermissions();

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

test('SCENARIO 1 — MASTER DATA GOVERNANCE', function () {
    $this->seed(ProductionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // 1. Verify menus can be opened by Admin
    $this->actingAs($admin)->get(route('users.index'))->assertOk();
    $this->actingAs($admin)->get(route('staff.index'))->assertOk();
    $this->actingAs($admin)->get(route('teams.index'))->assertOk();
    $this->actingAs($admin)->get(route('services.index'))->assertOk();
    $this->actingAs($admin)->get(route('service-ownership.index'))->assertOk();

    // 2. Verify Service: Korespondensi Pimpinan (Owner Team = SEKPRI)
    $kp = Service::where('code', 'KORESPONDENSI-PIMPINAN')->with('activeTeams')->first();
    expect($kp)->not->toBeNull()
        ->and($kp->activeTeams->pluck('code')->all())->toContain('SEKPRI');

    // 3. Verify Service: Uji Kompetensi (Owner Team = KOMPETENSI)
    $uk = Service::where('code', 'UJI-KOMPETENSI')->with('activeTeams')->first();
    expect($uk)->not->toBeNull()
        ->and($uk->activeTeams->pluck('code')->all())->toContain('KOMPETENSI');
});

test('SCENARIO 2 — GOOGLE OAUTH STAFF FLOW', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // New Google OAuth User created as Registered Visitor
    $oauthUser = User::factory()->create([
        'name' => 'Staf Baru OAuth',
        'email' => 'staf.baru@ditdaya.kemdiktisaintek.go.id',
    ]);
    $oauthUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $oauthUser->id]);

    // Admin promotes role: Registered Visitor -> Staff
    $promoteResponse = $this->actingAs($admin)->post(route('users.role', $oauthUser), [
        'role' => RoleName::STAFF->value,
    ]);
    $promoteResponse->assertRedirect();
    $promoteResponse->assertSessionHas('requires_team_assignment', true);

    // Verify staff profile created without team
    $staff = Staff::where('user_id', $oauthUser->id)->first();
    expect($staff)->not->toBeNull()
        ->and($staff->activeTeams()->count())->toBe(0);

    // Assign team KOMPETENSI
    $teamKompetensi = Team::firstOrCreate(
        ['code' => 'KOMPETENSI'],
        ['name' => 'Tim Kerja Kompetensi', 'is_active' => true]
    );

    $assignResponse = $this->actingAs($admin)->post(route('staff.teams.assign', $staff), [
        'team_ids' => [$teamKompetensi->id],
    ]);
    $assignResponse->assertRedirect();
    $assignResponse->assertSessionHasNoErrors();

    // Verify team_memberships created
    expect($staff->fresh()->activeTeams()->pluck('teams.id')->all())->toContain($teamKompetensi->id);

    // Logout and Login as newly promoted Staff -> Dashboard variant staff
    $dashboardResponse = $this->actingAs($oauthUser)->get(route('dashboard'));
    $dashboardResponse->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/index')
            ->where('layout_variant', 'staff')
        );
});

test('SCENARIO 3 — WALK IN VISITOR', function () {
    $this->seed(ProductionSeeder::class);

    // Monday at 10:00 WIB (kantor buka)
    $nowWib = Carbon::parse('2026-04-06 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($nowWib);

    $kp = Service::where('code', 'KORESPONDENSI-PIMPINAN')->first();
    $sekpri = Team::where('code', 'SEKPRI')->first();

    // Activate leadership service for today
    $admin = User::first();
    app(LeadershipServiceAvailabilityService::class)->open($admin, '2026-04-06');

    // Visitor submits buku tamu
    $guestbookService = app(PublicGuestbookService::class);
    $visit = $guestbookService->registerWalkIn([
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Tamu Pimpinan',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Merdeka No. 1',
        'jenis_identitas' => 'KTP',
        'nomor_identitas' => '3201010101010001',
        'telepon' => '081234567890',
        'email' => 'tamupimpinan@example.com',
        'instansi' => 'Universitas Indonesia',
        'jabatan' => 'Dosen',
        'layanan_id' => $kp->id,
        'catatan' => 'Audiensi tindak lanjut',
    ], null, $nowWib);

    expect($visit->service_id)->toBe($kp->id)
        ->and($visit->team_id)->toBeNull()
        ->and($visit->ticket_number)->toBeNull();

    $sekpriUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $sekpriStaff = Staff::factory()->create(['user_id' => $sekpriUser->id, 'is_active' => true]);
    $sekpri->memberships()->create(['staff_id' => $sekpriStaff->id, 'is_active' => true, 'joined_at' => $nowWib]);
    TeamAttendance::factory()->create([
        'team_id' => $sekpri->id,
        'attendance_date' => '2026-04-06',
        'status' => 'present',
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $sekpri, $sekpriStaff, $admin);
    $visit->refresh();

    expect($visit->team_id)->toBe($sekpri->id)
        ->and($visit->ticket_number)->toMatch('/^WS-\d+$/');
});

test('SCENARIO 4 — APPOINTMENT NORMAL', function () {
    $this->seed(ProductionSeeder::class);
    Storage::fake('assignment-letters');

    // Current time: Monday 09:00 WIB
    Carbon::setTestNow(Carbon::parse('2026-04-06 09:00:00', 'Asia/Jakarta'));

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);

    $uk = Service::where('code', 'UJI-KOMPETENSI')->first();
    $kompetensiTeam = Team::where('code', 'KOMPETENSI')->first();

    // Staff in KOMPETENSI
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id, 'is_active' => true]);
    $kompetensiTeam->activeStaff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $staff->services()->attach($uk->id);

    // Tuesday at 10:00 WIB
    $scheduledAt = '2026-04-07 10:00';

    $createResponse = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $uk->id,
        'scheduled_at' => $scheduledAt,
        'purpose' => 'Konsultasi UKOM',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 300, 'application/pdf'),
    ]);
    $createResponse->assertSessionHasNoErrors();
    $createResponse->assertRedirect(route('appointments.index'));

    $appointment = Appointment::where('visitor_id', $visitor->id)->first();
    expect($appointment)->not->toBeNull()
        ->and($appointment->status)->toBe('Pending');

    // Admin approves & assigns
    $admin = User::first();
    $this->actingAs($admin)->post(route('appointments.approve', $appointment));

    $assignResponse = $this->actingAs($admin)->put(route('appointments.assignment.update', $appointment), [
        'team_id' => $kompetensiTeam->id,
        'staff_id' => $staff->id,
        'reason' => 'Penugasan review UKOM',
    ]);
    $assignResponse->assertSessionHasNoErrors();

    $appointment->refresh();
    expect($appointment->team_id)->toBe($kompetensiTeam->id)
        ->and($appointment->staff_id)->toBe($staff->id);
});

test('SCENARIO 5 — GOOGLE CALENDAR', function () {
    $this->seed(ProductionSeeder::class);
    Storage::fake('assignment-letters');

    config([
        'google-calendar.enabled' => true,
        'google-calendar.location' => 'Ruang Rapat Ditdaya Lantai 5',
        'google-calendar.calendar_id' => 'primary@ditdaya.kemdiktisaintek.go.id',
    ]);

    $user = User::factory()->create(['email' => 'visitor.calendar@gmail.com']);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id, 'email' => 'visitor.calendar@gmail.com']);

    $uk = Service::where('code', 'UJI-KOMPETENSI')->first();
    $uk->update(['default_duration_minutes' => 60]);
    $kompetensiTeam = Team::where('code', 'KOMPETENSI')->first();

    $staffUser = User::factory()->create(['email' => 'pic.staff@ditdaya.kemdiktisaintek.go.id']);
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id, 'email' => 'pic.staff@ditdaya.kemdiktisaintek.go.id', 'is_active' => true]);
    $kompetensiTeam->activeStaff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $staff->services()->attach($uk->id);

    $admin = User::first();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $uk->id,
        'team_id' => $kompetensiTeam->id,
        'staff_id' => $staff->id,
        'assigned_by' => $admin->id,
        'assigned_at' => now(),
        'scheduled_at' => '2026-04-07 10:00:00',
        'original_scheduled_at' => '2026-04-07 10:00:00',
        'status' => 'Pending',
    ]);

    $path = 'letters/test.pdf';
    Storage::disk('assignment-letters')->put($path, 'dummy content');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'test.pdf',
        'file_size' => 100,
    ]);

    $this->actingAs($admin)->post(route('appointments.approve', $appointment));

    $appointment->refresh();
    expect($appointment->status)->toBe('Approved');

    // Verify outbox item created
    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    expect($outbox)->not->toBeNull()
        ->and($outbox->operation->value)->toBe('upsert');

    // Build payload and verify attendees (GC-6.3 invites PIC staff only, not visitor)
    $payloadBuilder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $payloadBuilder->build($appointment);

    $attendeeEmails = collect($payload['attendees'])->pluck('email')->all();
    expect($attendeeEmails)->toContain('pic.staff@ditdaya.kemdiktisaintek.go.id')
        ->and($attendeeEmails)->not->toContain('visitor.calendar@gmail.com');
});

test('SCENARIO 6 — REASSIGNMENT', function () {
    $this->seed(ProductionSeeder::class);
    Storage::fake('assignment-letters');

    config([
        'google-calendar.enabled' => true,
        'google-calendar.location' => 'Ruang Rapat Ditdaya Lantai 5',
        'google-calendar.calendar_id' => 'primary@ditdaya.kemdiktisaintek.go.id',
    ]);

    $user = User::factory()->create(['email' => 'visitor@gmail.com']);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id, 'email' => 'visitor@gmail.com']);

    $uk = Service::where('code', 'UJI-KOMPETENSI')->first();
    $uk->update(['default_duration_minutes' => 60]);
    $team = Team::where('code', 'KOMPETENSI')->first();

    // Staff A (Budi)
    $budiUser = User::factory()->create(['email' => 'budi@ditdaya.go.id']);
    $budi = Staff::factory()->create(['user_id' => $budiUser->id, 'name' => 'Budi', 'email' => 'budi@ditdaya.go.id', 'is_active' => true]);
    $team->activeStaff()->attach($budi->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $budi->services()->attach($uk->id);

    // Staff B (Siti)
    $sitiUser = User::factory()->create(['email' => 'siti@ditdaya.go.id']);
    $siti = Staff::factory()->create(['user_id' => $sitiUser->id, 'name' => 'Siti', 'email' => 'siti@ditdaya.go.id', 'is_active' => true]);
    $team->activeStaff()->attach($siti->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $siti->services()->attach($uk->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $uk->id,
        'team_id' => $team->id,
        'staff_id' => $budi->id,
        'scheduled_at' => '2026-04-07 10:00:00',
        'original_scheduled_at' => '2026-04-07 10:00:00',
        'status' => 'Pending',
    ]);

    $path = 'letters/test.pdf';
    Storage::disk('assignment-letters')->put($path, 'dummy');
    $appointment->assignmentLetter()->create(['file_path' => $path, 'file_name' => 'test.pdf', 'file_size' => 100]);

    $admin = User::first();
    $this->actingAs($admin)->post(route('appointments.approve', $appointment));

    // Admin reassigns: Budi -> Siti
    $this->actingAs($admin)->put(route('appointments.assignment.update', $appointment), [
        'team_id' => $team->id,
        'staff_id' => $siti->id,
        'reason' => 'Pergantian PIC ke Siti',
    ]);

    $appointment->refresh();
    expect($appointment->staff_id)->toBe($siti->id);

    // Verify updated attendees in new payload
    $payloadBuilder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $payloadBuilder->build($appointment);
    $attendeeEmails = collect($payload['attendees'])->pluck('email')->all();

    expect($attendeeEmails)->toContain('siti@ditdaya.go.id')
        ->and($attendeeEmails)->not->toContain('budi@ditdaya.go.id');
});

test('SCENARIO 7 — SERVICE OWNERSHIP CHANGE', function () {
    $this->seed(ProductionSeeder::class);

    $beasiswa = Service::where('code', 'BEASISWA')->first();
    $kualifikasi = Team::where('code', 'KUALIFIKASI')->first();
    $tmpt = Team::where('code', 'TMPT')->first();

    // 1. Existing appointment created under KUALIFIKASI
    $oldAppointment = Appointment::factory()->create([
        'service_id' => $beasiswa->id,
        'team_id' => $kualifikasi->id,
        'status' => 'Approved',
        'scheduled_at' => '2026-04-07 10:00:00',
    ]);

    // 2. Admin moves BEASISWA ownership from KUALIFIKASI to TMPT
    $admin = User::first();
    app(ServiceOwnershipService::class)->updateOwnership($beasiswa, $tmpt, $admin, [$tmpt->id]);

    // Old appointment team is NOT changed
    expect($oldAppointment->fresh()->team_id)->toBe($kualifikasi->id);

    // New service owner team is TMPT
    expect($beasiswa->activeTeams()->first()->code)->toBe('TMPT');
});

test('SCENARIO 8 — RBAC', function () {
    $this->seed(ProductionSeeder::class);

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);

    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    // Front Office cannot access service-ownership or users
    $this->actingAs($fo)->get(route('service-ownership.index'))->assertForbidden();
    $this->actingAs($fo)->get(route('users.index'))->assertForbidden();

    // Staff cannot access users or service-ownership
    $this->actingAs($staffUser)->get(route('users.index'))->assertForbidden();
    $this->actingAs($staffUser)->get(route('service-ownership.index'))->assertForbidden();

    // Visitor cannot access admin settings / google calendar
    $this->actingAs($visitorUser)->get(route('google-calendar.edit'))->assertForbidden();
});

test('SCENARIO 9 — AVAILABILITY', function () {
    $this->seed(ProductionSeeder::class);
    Storage::fake('assignment-letters');

    // Current time: Monday 09:00 WIB
    Carbon::setTestNow(Carbon::parse('2026-04-06 09:00:00', 'Asia/Jakarta'));

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::where('code', 'BEASISWA')->first();

    // 1. Booking at 12:30 (break time) -> rejected
    $resBreak = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-07 12:30',
        'purpose' => 'Konsultasi',
        'letter' => UploadedFile::fake()->create('surat.pdf', 200, 'application/pdf'),
    ]);
    $resBreak->assertSessionHasErrors(['scheduled_at']);

    // 2. Booking on Saturday -> rejected
    $resSaturday = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-11 10:00',
        'purpose' => 'Konsultasi Sabtu',
        'letter' => UploadedFile::fake()->create('surat.pdf', 200, 'application/pdf'),
    ]);
    $resSaturday->assertSessionHasErrors(['scheduled_at']);

    // 3. Booking tomorrow at 10:00 -> success
    $resTomorrow = $this->actingAs($user)->post(route('appointments.store'), [
        'service_id' => $service->id,
        'scheduled_at' => '2026-04-07 10:00',
        'purpose' => 'Konsultasi Besok',
        'letter' => UploadedFile::fake()->create('surat.pdf', 200, 'application/pdf'),
    ]);
    $resTomorrow->assertSessionHasNoErrors();
    $resTomorrow->assertRedirect(route('appointments.index'));
});

test('SCENARIO 10 — STRICT MODE', function () {
    $this->seed(ProductionSeeder::class);

    $admin = User::first();

    // Browse dashboard, visits, appointments, services, staff, teams under Model::shouldBeStrict(true)
    $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    $this->actingAs($admin)->get(route('visits.index'))->assertOk();
    $this->actingAs($admin)->get(route('appointments.index'))->assertOk();
    $this->actingAs($admin)->get(route('services.index'))->assertOk();
    $this->actingAs($admin)->get(route('staff.index'))->assertOk();
    $this->actingAs($admin)->get(route('teams.index'))->assertOk();
});
