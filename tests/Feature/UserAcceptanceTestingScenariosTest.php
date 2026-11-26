<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\IdentificationType;
use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Position;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Notifications\PasswordChangedNotification;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserAcceptanceTestingScenariosTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $foUser;

    protected User $staffUser1;

    protected User $staffUser2;

    protected Staff $staff1;

    protected Staff $staff2;

    protected User $visitorUser1;

    protected User $visitorUser2;

    protected Visitor $visitor1;

    protected Visitor $visitor2;

    protected Position $posPranata;

    protected Position $posAnalis;

    protected Service $serviceAkreditasi;

    protected Service $serviceKelembagaan;

    protected Team $teamAkreditasi;

    protected function setUp(): void
    {
        parent::setUp();

        app(RbacService::class)->syncRolesAndPermissions();
        Storage::fake('public');

        // Master Data Jabatan & Layanan
        $this->posPranata = Position::factory()->create(['name' => 'Pranata Komputer Ahli Muda', 'is_active' => true]);
        $this->posAnalis = Position::factory()->create(['name' => 'Analis Kebijakan Ahli Pertama', 'is_active' => true]);

        $this->serviceAkreditasi = Service::factory()->create(['name' => 'Konsultasi Akreditasi', 'is_active' => true]);
        $this->serviceKelembagaan = Service::factory()->create(['name' => 'Layanan Kelembagaan PT', 'is_active' => true]);
        $this->teamAkreditasi = Team::factory()->create(['is_active' => true]);
        $this->teamAkreditasi->services()->attach($this->serviceAkreditasi->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
        $this->teamAkreditasi->services()->attach($this->serviceKelembagaan->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

        // Default Service Hours (Mon-Thu active 08:00-16:00, Fri-Sun inactive)
        $schedules = [
            1 => ['Senin', true, '08:00', '16:00'],
            2 => ['Selasa', true, '08:00', '16:00'],
            3 => ['Rabu', true, '08:00', '16:00'],
            4 => ['Kamis', true, '08:00', '16:00'],
            5 => ['Jumat', false, '08:00', '15:00'],
            6 => ['Sabtu', false, '08:00', '12:00'],
            7 => ['Minggu', false, '08:00', '12:00'],
        ];
        foreach ($schedules as $day => [$name, $active, $open, $close]) {
            ServiceHour::updateOrCreate(
                ['day_of_week' => $day],
                [
                    'day_name' => $name,
                    'is_active' => $active,
                    'open_time' => $open,
                    'close_time' => $close,
                    'notes' => $active ? 'Layanan reguler' : 'Hari nonaktif',
                ]
            );
        }

        // 1. Akun Administrator
        $this->adminUser = User::factory()->create([
            'name' => 'Bambang Administrator',
            'email' => 'admin.uat@kemdiktisaintek.go.id',
            'password' => Hash::make('AdminUatPass123!'),
        ]);
        $this->adminUser->assignRole(RoleName::ADMINISTRATOR->value);

        // 2. Akun Front Office
        $this->foUser = User::factory()->create([
            'name' => 'Rina Resepsionis',
            'email' => 'fo.uat@kemdiktisaintek.go.id',
            'password' => Hash::make('FoUatPass123!'),
        ]);
        $this->foUser->assignRole(RoleName::FRONT_OFFICE->value);

        // 3. Akun & Profil Pegawai 1
        $this->staffUser1 = User::factory()->create([
            'name' => 'Dr. Hendra Gunawan',
            'email' => 'hendra.staff@kemdiktisaintek.go.id',
            'password' => Hash::make('Staff1UatPass123!'),
        ]);
        $this->staffUser1->assignRole(RoleName::STAFF->value);
        $this->staff1 = Staff::factory()->create([
            'user_id' => $this->staffUser1->id,
            'position_id' => $this->posPranata->id,
            'name' => $this->staffUser1->name,
            'email' => $this->staffUser1->email,
            'is_active' => true,
        ]);
        $this->staff1->services()->attach([$this->serviceAkreditasi->id, $this->serviceKelembagaan->id]);
        TeamMembership::factory()->create(['team_id' => $this->teamAkreditasi->id, 'staff_id' => $this->staff1->id, 'is_active' => true]);
        StaffAttendance::factory()->create(['staff_id' => $this->staff1->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

        // 4. Akun & Profil Pegawai 2
        $this->staffUser2 = User::factory()->create([
            'name' => 'Nurul Hidayati, M.T.',
            'email' => 'nurul.staff@kemdiktisaintek.go.id',
            'password' => Hash::make('Staff2UatPass123!'),
        ]);
        $this->staffUser2->assignRole(RoleName::STAFF->value);
        $this->staff2 = Staff::factory()->create([
            'user_id' => $this->staffUser2->id,
            'position_id' => $this->posAnalis->id,
            'name' => $this->staffUser2->name,
            'email' => $this->staffUser2->email,
            'is_active' => true,
        ]);
        $this->staff2->services()->attach([$this->serviceAkreditasi->id]);
        TeamMembership::factory()->create(['team_id' => $this->teamAkreditasi->id, 'staff_id' => $this->staff2->id, 'is_active' => true]);
        StaffAttendance::factory()->create(['staff_id' => $this->staff2->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

        // 5. Akun & Profil Pengunjung 1
        $this->visitorUser1 = User::factory()->create([
            'name' => 'Prof. Ir. Joko Widodo, Ph.D',
            'email' => 'joko.visitor@universitas.ac.id',
            'password' => Hash::make('Visitor1Pass123!'),
        ]);
        $this->visitorUser1->assignRole(RoleName::REGISTERED_VISITOR->value);
        $this->visitor1 = Visitor::factory()->create([
            'user_id' => $this->visitorUser1->id,
            'name' => $this->visitorUser1->name,
            'email' => $this->visitorUser1->email,
            'gender' => 'L',
            'identification_type' => IdentificationType::NIK->value,
            'identification_number' => '3271012345670001',
            'phone' => '081234567890',
            'institution_name' => 'Universitas Indonesia',
        ]);

        // 6. Akun & Profil Pengunjung 2
        $this->visitorUser2 = User::factory()->create([
            'name' => 'Dr. Maya Kartika',
            'email' => 'maya.visitor@itb.ac.id',
            'password' => Hash::make('Visitor2Pass123!'),
        ]);
        $this->visitorUser2->assignRole(RoleName::REGISTERED_VISITOR->value);
        $this->visitor2 = Visitor::factory()->create([
            'user_id' => $this->visitorUser2->id,
            'name' => $this->visitorUser2->name,
            'email' => $this->visitorUser2->email,
            'gender' => 'P',
            'identification_type' => IdentificationType::NUPTK->value,
            'identification_number' => '9876543210123456',
            'phone' => '081298765432',
            'institution_name' => 'Institut Teknologi Bandung',
        ]);
    }

    // =========================================================================
    // UAT-ADM: ADMINISTRATOR OPERATIONAL SCENARIOS
    // =========================================================================

    public function test_uat_adm_01_admin_universal_dashboard_and_crud(): void
    {
        $this->actingAs($this->adminUser);

        // 1. Dashboard
        $resDashboard = $this->get(route('dashboard'))->assertOk();
        $resDashboard->assertInertia(fn ($page) => $page->where('layout_variant', 'admin')->has('summary'));

        // 2. Kelola Jabatan CRUD (no code field)
        $resCreatePos = $this->post(route('positions.store'), [
            'name' => 'Arsiparis Ahli Pertama',
            'description' => 'Pengelola arsip digital',
            'is_active' => true,
        ]);
        $resCreatePos->assertRedirect(route('positions.index'));
        $this->assertDatabaseHas('positions', ['name' => 'Arsiparis Ahli Pertama']);

        // 3. Kelola Pengguna (Staf) dengan Dropdown Jabatan & Tim
        $newPos = Position::where('name', 'Arsiparis Ahli Pertama')->first();
        $resCreateStaff = $this->post(route('staff.store'), [
            'name' => 'Aris Arsiparis',
            'email' => 'aris.staff@kemdiktisaintek.go.id',
            'phone' => '081234569999',
            'position_id' => $newPos->id,
            'is_active' => true,
            'team_ids' => [$this->teamAkreditasi->id],
            'services' => [$this->serviceAkreditasi->id],
        ]);
        $resCreateStaff->assertRedirect(route('staff.index'));
        $this->assertDatabaseHas('staff', [
            'email' => 'aris.staff@kemdiktisaintek.go.id',
            'position_id' => $newPos->id,
        ]);

        // 4. Kelola Waktu Layanan
        $resUpdateServiceHours = $this->from(route('service-hours.index'))->put(route('service-hours.update'), [
            'schedules' => [
                ['day_of_week' => 1, 'day_name' => 'Senin', 'is_active' => true, 'open_time' => '08:30', 'close_time' => '16:30', 'notes' => 'Senin baru'],
                ['day_of_week' => 2, 'day_name' => 'Selasa', 'is_active' => true, 'open_time' => '08:30', 'close_time' => '16:30', 'notes' => 'Selasa baru'],
                ['day_of_week' => 3, 'day_name' => 'Rabu', 'is_active' => true, 'open_time' => '08:30', 'close_time' => '16:30', 'notes' => 'Rabu baru'],
                ['day_of_week' => 4, 'day_name' => 'Kamis', 'is_active' => true, 'open_time' => '08:30', 'close_time' => '16:30', 'notes' => 'Kamis baru'],
                ['day_of_week' => 5, 'day_name' => 'Jumat', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '15:00', 'notes' => 'Jumat nonaktif'],
                ['day_of_week' => 6, 'day_name' => 'Sabtu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '12:00', 'notes' => 'Sabtu libur'],
                ['day_of_week' => 7, 'day_name' => 'Minggu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '12:00', 'notes' => 'Minggu libur'],
            ],
        ]);
        $resUpdateServiceHours->assertRedirect(route('service-hours.index'));
        $this->assertDatabaseHas('service_hours', ['day_of_week' => 1, 'open_time' => '08:30']);
    }

    // =========================================================================
    // UAT-FO: FRONT OFFICE OPERATIONAL SCENARIOS
    // =========================================================================

    public function test_uat_fo_01_operational_flow_and_administrative_restrictions(): void
    {
        Storage::fake('assignment-letters');
        TeamAttendance::factory()->create([
            'team_id' => $this->teamAkreditasi->id,
            'attendance_date' => now('Asia/Jakarta')->toDateString(),
            'status' => 'present',
        ]);

        $this->actingAs($this->foUser);

        // 1. Dashboard Operasional
        $resFoDash = $this->get(route('dashboard'))->assertOk();
        $resFoDash->assertInertia(fn ($page) => $page->where('layout_variant', 'front_office'));

        // 2. Front Office manages walk-in visitor arrival lifecycle
        $visit = Visit::factory()->create([
            'team_id' => $this->teamAkreditasi->id,
            'staff_id' => $this->staff1->id,
            'assigned_by' => $this->foUser->id,
            'assigned_at' => now(),
            'visitor_id' => $this->visitor1->id,
            'service_id' => $this->serviceAkreditasi->id,
            'visit_source' => VisitSource::WALK_IN->value,
            'visit_status' => VisitStatus::CREATED->value,
        ]);
        $path = "assignment-letters/uat-fo-{$visit->id}.pdf";
        Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
        $visit->assignmentLetter()->create([
            'file_path' => $path,
            'file_name' => 'surat-tugas.pdf',
            'file_size' => 512,
        ]);

        // Verify arrival
        $this->post(route('visits.verify', $visit))->assertRedirect();
        $this->assertEquals(VisitStatus::VERIFIED->value, $visit->fresh()->visit_status);

        $this->assertFalse(Route::has('visits.check-in'));
        $this->assertFalse(Route::has('visits.waiting'));

        // Start Service
        $this->post(route('visits.start-service', $visit))->assertRedirect();
        $this->assertEquals(VisitStatus::IN_SERVICE->value, $visit->fresh()->visit_status);

        // Complete Service
        $this->post(route('visits.complete', $visit))->assertRedirect();
        $this->assertEquals(VisitStatus::COMPLETED->value, $visit->fresh()->visit_status);

        // 3. FO Can manage Service Hours
        $this->get(route('service-hours.index'))->assertOk();

        // 4. Feedback evaluation is integrated into Monitoring Layanan.
        $this->get(route('feedback.redirect'))->assertRedirect(route('service-monitoring.index'));
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('positions.index'))->assertForbidden();
    }

    // =========================================================================
    // UAT-STF: STAFF APPOINTMENT & DATA ISOLATION SCENARIOS
    // =========================================================================

    public function test_uat_stf_01_staff_approval_rejection_and_isolation(): void
    {
        Storage::fake('assignment-letters');

        // 1. Staff 1 receives appointment from Visitor 1
        $appointmentStaff1 = Appointment::factory()->create([
            'team_id' => $this->teamAkreditasi->id,
            'staff_id' => $this->staff1->id,
            'assigned_by' => $this->adminUser->id,
            'assigned_at' => now(),
            'visitor_id' => $this->visitor1->id,
            'service_id' => $this->serviceAkreditasi->id,
            'status' => AppointmentStatus::PENDING->value,
            'scheduled_at' => Carbon::parse('next Tuesday 09:00:00', 'Asia/Jakarta'),
        ]);
        $path1 = "assignment-letters/uat-stf-{$appointmentStaff1->id}.pdf";
        Storage::disk('assignment-letters')->put($path1, 'dummy pdf content');
        $appointmentStaff1->assignmentLetter()->create([
            'file_path' => $path1,
            'file_name' => 'surat-tugas.pdf',
            'file_size' => 512,
        ]);

        // 2. Staff 2 receives appointment from Visitor 2
        $appointmentStaff2 = Appointment::factory()->create([
            'staff_id' => $this->staff2->id,
            'visitor_id' => $this->visitor2->id,
            'service_id' => $this->serviceAkreditasi->id,
            'status' => AppointmentStatus::PENDING->value,
            'scheduled_at' => Carbon::parse('next Wednesday 10:00:00', 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->staffUser1);

        // Staff 1 can approve own appointment
        $this->post(route('appointments.approve', $appointmentStaff1))->assertRedirect();
        $this->assertEquals(AppointmentStatus::APPROVED->value, $appointmentStaff1->fresh()->status);

        // Staff 1 CANNOT approve, reject, or view Staff 2 appointment
        $this->get(route('appointments.show', $appointmentStaff2))->assertForbidden();
        $this->post(route('appointments.approve', $appointmentStaff2))->assertForbidden();
        $this->post(route('appointments.reject', $appointmentStaff2), ['reason' => 'Hack'])->assertForbidden();

        // Staff 1 can reject own appointment with reason
        $appointmentToReject = Appointment::factory()->create([
            'staff_id' => $this->staff1->id,
            'visitor_id' => $this->visitor2->id,
            'service_id' => $this->serviceAkreditasi->id,
            'status' => AppointmentStatus::PENDING->value,
            'scheduled_at' => Carbon::parse('next Thursday 14:00:00', 'Asia/Jakarta'),
        ]);
        $this->post(route('appointments.reject', $appointmentToReject), [
            'reason' => 'Sedang memimpin rapat akreditasi',
        ])->assertRedirect();
        $this->assertEquals(AppointmentStatus::REJECTED->value, $appointmentToReject->fresh()->status);
        $this->assertEquals('Sedang memimpin rapat akreditasi', $appointmentToReject->fresh()->rejection_reason);
    }

    // =========================================================================
    // UAT-VIS: VISITOR COMPLETE JOURNEY, WALK-IN & AUTH SCENARIOS
    // =========================================================================

    public function test_uat_vis_01_visitor_complete_lifecycle_and_feedback(): void
    {
        $this->travelTo(Carbon::parse('next Tuesday 08:00:00', 'Asia/Jakarta'));

        // 1. Visitor submits appointment request
        $this->actingAs($this->visitorUser1);
        $resApp = $this->post(route('appointments.store'), [
            'service_id' => $this->serviceAkreditasi->id,
            'scheduled_at' => Carbon::parse('next Wednesday 09:30:00', 'Asia/Jakarta')->format('Y-m-d H:i:s'),
            'purpose' => 'Konsultasi pembukaan prodi baru',
            'letter' => UploadedFile::fake()->create('surat_tugas_rektor.pdf', 800, 'application/pdf'),
        ]);
        $resApp->assertRedirect();
        $appointment = Appointment::where('visitor_id', $this->visitor1->id)->latest()->first();
        $this->assertNotNull($appointment);
        $this->assertEquals(AppointmentStatus::PENDING->value, $appointment->status);

        // 2. Internal assignment precedes Staff approval.
        app(MeetingAssignmentService::class)->assign($appointment, $this->teamAkreditasi, $this->staff1, $this->adminUser);
        $this->actingAs($this->staffUser1);
        $this->post(route('appointments.approve', $appointment))->assertRedirect();

        // 3. Operational arrival (FO checks in and completes service)
        $visit = Visit::factory()->create([
            'appointment_id' => $appointment->id,
            'staff_id' => $this->staff1->id,
            'visitor_id' => $this->visitor1->id,
            'service_id' => $this->serviceAkreditasi->id,
            'visit_source' => VisitSource::APPOINTMENT->value,
            'visit_status' => VisitStatus::IN_SERVICE->value,
        ]);
        $this->actingAs($this->foUser);
        $this->post(route('visits.complete', $visit))->assertRedirect();

        // 4. Visitor submits rating feedback (5 stars)
        $this->actingAs($this->visitorUser1);
        $this->post(route('feedback.store', $visit), [
            'rating' => 5,
            'comment' => 'Pelayanan luar biasa cepat, solutif, dan ramah.',
        ])->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'visit_id' => $visit->id,
            'rating' => 5,
            'comment' => 'Pelayanan luar biasa cepat, solutif, dan ramah.',
        ]);
    }

    public function test_uat_vis_02_walk_in_validations_and_service_hours(): void
    {
        Storage::fake('assignment-letters');

        // 1. Walk-in within active schedule (Tuesday 10:00 WIB)
        $this->travelTo(Carbon::parse('next Tuesday 10:00:00', 'Asia/Jakarta'));
        presentServiceTeam($this->serviceAkreditasi);
        StaffAttendance::factory()->create(['staff_id' => $this->staff1->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
        $resValid = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
            'registration_key' => (string) Str::uuid(),
            'nama_lengkap' => 'Budi Utomo, M.Sc',
            'jenis_kelamin' => 'L',
            'alamat' => 'Jl. Salemba Raya No. 4',
            'jenis_identitas' => IdentificationType::NIK->value,
            'nomor_identitas' => '3171012345678901',
            'telepon' => '081234567899',
            'email' => 'tamu@example.com',
            'instansi' => 'Universitas Negeri Jakarta',
            'jabatan' => 'Kaprodi Sistem Informasi',
            'layanan_id' => $this->serviceAkreditasi->id,
            'catatan' => 'Konsultasi layanan.',
            'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
        ]);
        $resValid->assertRedirect(route('guestbook.create'));
        $resValid->assertSessionHas('success');
        $this->assertDatabaseHas('visitors', ['identification_number' => '3171012345678901']);

        // 2. Walk-in on inactive day (Sunday 10:00 WIB) -> Blocked
        $this->travelTo(Carbon::parse('next Sunday 10:00:00', 'Asia/Jakarta'));
        $resSunday = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
            'registration_key' => (string) Str::uuid(),
            'nama_lengkap' => 'Pengunjung Minggu',
            'jenis_kelamin' => 'L',
            'alamat' => 'Jl. Salemba Raya No. 4',
            'jenis_identitas' => IdentificationType::NIK->value,
            'nomor_identitas' => '3171012345678902',
            'telepon' => '081234567899',
            'email' => 'tamu@example.com',
            'instansi' => 'Universitas Negeri Jakarta',
            'jabatan' => 'Kaprodi',
            'layanan_id' => $this->serviceAkreditasi->id,
            'catatan' => 'Konsultasi layanan.',
            'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
        ]);
        $resSunday->assertRedirect(route('guestbook.create'));
        $resSunday->assertSessionHas('error');
    }

    // =========================================================================
    // UAT-FB: FEEDBACK DISTRIBUTION (1-5 STARS) & EVALUATION AGGREGATION
    // =========================================================================

    public function test_uat_fb_01_feedback_evaluation_uses_monitoring_layanan(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('feedback.redirect'))
            ->assertRedirect(route('service-monitoring.index'));

        $this->get(route('service-monitoring.index'))->assertOk();
        $this->assertFalse(Route::has('feedback.destroy'));
    }

    // =========================================================================
    // UAT-EML: TRANSACTIONAL EMAILS AND SECURITY NOTIFICATIONS
    // =========================================================================

    public function test_uat_eml_01_transactional_email_notifications(): void
    {
        Notification::fake();

        // 1. Verify Email Notification
        $this->visitorUser1->sendEmailVerificationNotification();
        Notification::assertSentTo($this->visitorUser1, VerifyEmail::class);

        // 2. Password Reset Notification
        $this->visitorUser1->sendPasswordResetNotification('sample-secure-token-123456');
        Notification::assertSentTo($this->visitorUser1, ResetPassword::class);

        // 3. Password Changed Notification
        $this->visitorUser1->notify(new PasswordChangedNotification);
        Notification::assertSentTo($this->visitorUser1, PasswordChangedNotification::class);
    }
}
