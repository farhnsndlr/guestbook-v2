<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\IdentificationType;
use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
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
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComprehensiveSystemVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $frontOffice;

    protected User $staffUserA;

    protected User $staffUserB;

    protected Staff $staffA;

    protected Staff $staffB;

    protected User $visitorUserA;

    protected User $visitorUserB;

    protected Visitor $visitorA;

    protected Visitor $visitorB;

    protected Position $position;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        app(RbacService::class)->syncRolesAndPermissions();
        Storage::fake('public');

        // Master Data
        $this->position = Position::factory()->create(['name' => 'Pranata Komputer Ahli Muda', 'is_active' => true]);
        $this->service = Service::factory()->create(['name' => 'Konsultasi Kelembagaan', 'is_active' => true]);

        // Default Service Hours (Mon-Thu 08:00-16:00 active, Fri-Sun inactive)
        $days = [
            1 => ['Senin', true, '08:00', '16:00'],
            2 => ['Selasa', true, '08:00', '16:00'],
            3 => ['Rabu', true, '08:00', '16:00'],
            4 => ['Kamis', true, '08:00', '16:00'],
            5 => ['Jumat', false, '08:00', '15:00'],
            6 => ['Sabtu', false, '08:00', '12:00'],
            7 => ['Minggu', false, '08:00', '12:00'],
        ];
        foreach ($days as $day => [$name, $active, $open, $close]) {
            ServiceHour::updateOrCreate(
                ['day_of_week' => $day],
                [
                    'day_name' => $name,
                    'is_active' => $active,
                    'open_time' => $open,
                    'close_time' => $close,
                    'notes' => $active ? 'Layanan reguler' : 'Hari libur/nonaktif',
                ]
            );
        }

        // 1. Admin User
        $this->admin = User::factory()->create([
            'name' => 'Super Administrator',
            'email' => 'admin@ditdaya.test',
            'password' => Hash::make('AdminSecret123!'),
        ]);
        $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

        // 2. Front Office User
        $this->frontOffice = User::factory()->create([
            'name' => 'Petugas Front Office',
            'email' => 'fo@ditdaya.test',
            'password' => Hash::make('FoSecret123!'),
        ]);
        $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

        // 3. Staff User A & Staff Model
        $this->staffUserA = User::factory()->create([
            'name' => 'Dr. Budi Santoso',
            'email' => 'budi.staff@ditdaya.test',
            'password' => Hash::make('StaffSecret123!'),
        ]);
        $this->staffUserA->assignRole(RoleName::STAFF->value);
        $this->staffA = Staff::factory()->create([
            'user_id' => $this->staffUserA->id,
            'position_id' => $this->position->id,
            'name' => $this->staffUserA->name,
            'email' => $this->staffUserA->email,
            'is_active' => true,
        ]);
        $this->staffA->services()->attach($this->service->id);
        StaffAttendance::factory()->create(['staff_id' => $this->staffA->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

        // 4. Staff User B & Staff Model
        $this->staffUserB = User::factory()->create([
            'name' => 'Siti Rahma, M.Kom',
            'email' => 'siti.staff@ditdaya.test',
            'password' => Hash::make('StaffSecret123!'),
        ]);
        $this->staffUserB->assignRole(RoleName::STAFF->value);
        $this->staffB = Staff::factory()->create([
            'user_id' => $this->staffUserB->id,
            'position_id' => $this->position->id,
            'name' => $this->staffUserB->name,
            'email' => $this->staffUserB->email,
            'is_active' => true,
        ]);
        $this->staffB->services()->attach($this->service->id);
        StaffAttendance::factory()->create(['staff_id' => $this->staffB->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

        // 5. Visitor User A & Visitor Model
        $this->visitorUserA = User::factory()->create([
            'name' => 'Ahmad Pengunjung',
            'email' => 'ahmad.visitor@example.com',
            'password' => Hash::make('VisitorSecret123!'),
        ]);
        $this->visitorUserA->assignRole(RoleName::REGISTERED_VISITOR->value);
        $this->visitorA = Visitor::factory()->create([
            'user_id' => $this->visitorUserA->id,
            'name' => $this->visitorUserA->name,
            'email' => $this->visitorUserA->email,
            'gender' => 'L',
            'identification_type' => IdentificationType::NIK->value,
            'identification_number' => '3171012345670001',
            'phone' => '081234567890',
            'institution_name' => 'Universitas Indonesia',
        ]);

        // 6. Visitor User B & Visitor Model
        $this->visitorUserB = User::factory()->create([
            'name' => 'Dewi Pengunjung',
            'email' => 'dewi.visitor@example.com',
            'password' => Hash::make('VisitorSecret123!'),
        ]);
        $this->visitorUserB->assignRole(RoleName::REGISTERED_VISITOR->value);
        $this->visitorB = Visitor::factory()->create([
            'user_id' => $this->visitorUserB->id,
            'name' => $this->visitorUserB->name,
            'email' => $this->visitorUserB->email,
            'gender' => 'P',
            'identification_type' => IdentificationType::NIK->value,
            'identification_number' => '3171012345670002',
            'phone' => '081234567891',
            'institution_name' => 'Institut Teknologi Bandung',
        ]);
    }

    // =========================================================================
    // SECTION 1 & 2: ROLE ACCESS & AUTHORIZATION ISOLATION MATRIX
    // =========================================================================

    public function test_administrator_has_full_access_to_all_modules(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('users.index'))->assertOk();
        $this->get(route('positions.index'))->assertOk();
        $this->get(route('service-hours.index'))->assertOk();
        $this->get(route('appointments.index'))->assertOk();
        $this->get(route('visits.index'))->assertOk();
        $this->get(route('visitors.index'))->assertOk();
        $this->get(route('feedback.redirect'))->assertRedirect(route('service-monitoring.index'));
    }

    public function test_front_office_can_view_feedback_but_is_restricted_from_admin_management(): void
    {
        $this->actingAs($this->frontOffice);

        // Allowed
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('service-hours.index'))->assertOk();
        $this->get(route('appointments.index'))->assertOk();
        $this->get(route('visits.index'))->assertOk();
        $this->get(route('visitors.index'))->assertOk();
        $this->get(route('feedback.redirect'))->assertRedirect(route('service-monitoring.index'));

        // Forbidden
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('positions.index'))->assertForbidden();
    }

    public function test_staff_is_restricted_from_administrative_modules(): void
    {
        $this->actingAs($this->staffUserA);

        // Allowed
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('appointments.index'))->assertOk();
        $this->get(route('visits.index'))->assertOk();
        $this->get(route('feedback.redirect'))->assertRedirect(route('service-monitoring.index'));

        // Forbidden
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('positions.index'))->assertForbidden();
        $this->get(route('service-hours.index'))->assertForbidden();
        $this->get(route('visitors.index'))->assertForbidden();
    }

    public function test_visitor_is_restricted_from_all_staff_and_admin_modules(): void
    {
        $this->actingAs($this->visitorUserA);

        // Allowed
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('appointments.index'))->assertRedirect(route('history.index', ['type' => 'appointment']));
        $this->get(route('feedback.redirect'))->assertRedirect(route('service-monitoring.index'));

        // Forbidden
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('positions.index'))->assertForbidden();
        $this->get(route('service-hours.index'))->assertForbidden();
        $this->get(route('visits.index'))->assertForbidden();
        $this->get(route('visitors.index'))->assertForbidden();
    }

    // =========================================================================
    // SECTION 3 & 5: DATA SCOPING & IDOR PROTECTION
    // =========================================================================

    public function test_staff_a_cannot_view_or_manipulate_staff_b_appointment(): void
    {
        $appointmentB = Appointment::factory()->create([
            'staff_id' => $this->staffB->id,
            'visitor_id' => $this->visitorA->id,
            'service_id' => $this->service->id,
            'status' => AppointmentStatus::PENDING->value,
            'scheduled_at' => Carbon::parse('next Tuesday 09:00:00', 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->staffUserA);

        // Cannot view detail
        $this->get(route('appointments.show', $appointmentB->id))->assertForbidden();

        // Cannot approve
        $this->post(route('appointments.approve', $appointmentB->id))->assertForbidden();

        // Cannot reject
        $this->post(route('appointments.reject', $appointmentB->id), [
            'reason' => 'Bypass attempt',
        ])->assertForbidden();

        // Cannot reschedule
        $this->post(route('appointments.reschedule', $appointmentB->id), [
            'scheduled_at' => Carbon::parse('next Wednesday 10:00:00', 'Asia/Jakarta')->format('Y-m-d\TH:i'),
            'notes' => 'Bypass attempt',
        ])->assertForbidden();
    }

    public function test_visitor_a_cannot_view_or_manipulate_visitor_b_appointment(): void
    {
        $appointmentB = Appointment::factory()->create([
            'staff_id' => $this->staffA->id,
            'visitor_id' => $this->visitorB->id,
            'service_id' => $this->service->id,
            'status' => AppointmentStatus::PENDING->value,
            'scheduled_at' => Carbon::parse('next Tuesday 09:00:00', 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->visitorUserA);

        // Cannot view detail
        $this->get(route('appointments.show', $appointmentB->id))->assertForbidden();

        // Cannot edit
        $this->get(route('appointments.edit', $appointmentB->id))->assertForbidden();
    }

    public function test_legacy_feedback_management_is_replaced_by_monitoring(): void
    {
        $this->actingAs($this->admin)
            ->get(route('feedback.redirect'))
            ->assertRedirect(route('service-monitoring.index'));

        $this->get(route('service-monitoring.index'))->assertOk();
        $this->assertFalse(Route::has('feedback.destroy'));
    }

    // =========================================================================
    // SECTION 7 & 8: APPOINTMENT LIFECYCLE & VALIDATION
    // =========================================================================

    public function test_complete_appointment_lifecycle_with_validation_and_visit_transition(): void
    {
        Storage::fake('assignment-letters');

        // Travel to Tuesday 08:30 WIB
        $this->travelTo(Carbon::parse('next Tuesday 08:30:00', 'Asia/Jakarta'));
        StaffAttendance::factory()->create(['staff_id' => $this->staffA->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
        $team = Team::factory()->create(['is_active' => true]);
        $team->services()->attach($this->service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
        TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $this->staffA->id, 'is_active' => true]);
        TeamAttendance::factory()->create([
            'team_id' => $team->id,
            'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(),
            'status' => 'present',
        ]);

        // 1. Visitor submits appointment on Wednesday 09:00 WIB
        $this->actingAs($this->visitorUserA);
        $appointmentTime = Carbon::parse('next Wednesday 09:00:00', 'Asia/Jakarta');

        $response = $this->post(route('appointments.store'), [
            'service_id' => $this->service->id,
            'scheduled_at' => $appointmentTime->format('Y-m-d H:i:s'),
            'purpose' => 'Konsultasi akreditasi prodi',
            'letter' => UploadedFile::fake()->create('surat_tugas.pdf', 500, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $appointment = Appointment::where('visitor_id', $this->visitorA->id)->latest()->first();
        $this->assertNotNull($appointment);
        $this->assertEquals(AppointmentStatus::PENDING->value, $appointment->status);

        // 2. Internal assignment precedes Staff approval.
        app(MeetingAssignmentService::class)->assign($appointment, $team, $this->staffA, $this->admin);
        $this->actingAs($this->staffUserA);
        $this->post(route('appointments.approve', $appointment->id))->assertRedirect();
        $appointment->refresh();
        $this->assertEquals(AppointmentStatus::APPROVED->value, $appointment->status);

        // 3. Create Visit for Approved Appointment and process lifecycle
        $visit = Visit::factory()->create([
            'appointment_id' => $appointment->id,
            'team_id' => $team->id,
            'staff_id' => $this->staffA->id,
            'assigned_by' => $this->admin->id,
            'assigned_at' => now(),
            'visitor_id' => $this->visitorA->id,
            'service_id' => $this->service->id,
            'visit_source' => 'Appointment',
            'visit_status' => 'Created',
        ]);
        $visitPath = "assignment-letters/csv-visit-{$visit->id}.pdf";
        Storage::disk('assignment-letters')->put($visitPath, 'dummy pdf content');
        $visit->assignmentLetter()->create([
            'file_path' => $visitPath,
            'file_name' => 'surat-tugas.pdf',
            'file_size' => 500,
        ]);

        $this->actingAs($this->frontOffice);

        // FO verifies, starts service, then completes.
        $this->post(route('visits.verify', $visit))->assertRedirect();
        $this->post(route('visits.start-service', $visit))->assertRedirect();
        $this->post(route('visits.complete', $visit))->assertRedirect();

        $visit->refresh();
        $this->assertEquals(VisitStatus::COMPLETED->value, $visit->visit_status);

        // 4. Visitor submits feedback
        $this->actingAs($this->visitorUserA);
        $this->post(route('feedback.store', $visit), [
            'rating' => 5,
            'comment' => 'Pelayanan tepat waktu dan sangat informatif.',
        ])->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'visit_id' => $visit->id,
            'rating' => 5,
            'comment' => 'Pelayanan tepat waktu dan sangat informatif.',
        ]);
    }

    public function test_appointment_rejection_requires_reason(): void
    {
        $appointment = Appointment::factory()->create([
            'staff_id' => $this->staffA->id,
            'visitor_id' => $this->visitorA->id,
            'service_id' => $this->service->id,
            'status' => AppointmentStatus::PENDING->value,
            'scheduled_at' => Carbon::parse('next Tuesday 09:00:00', 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->staffUserA);

        // Rejection without reason fails
        $response = $this->post(route('appointments.reject', $appointment->id), [
            'reason' => '',
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('error');

        // Rejection with reason succeeds
        $response = $this->post(route('appointments.reject', $appointment->id), [
            'reason' => 'Sedang melaksanakan dinas luar kota',
        ]);
        $response->assertRedirect();
        $appointment->refresh();
        $this->assertEquals(AppointmentStatus::REJECTED->value, $appointment->status);
        $this->assertEquals('Sedang melaksanakan dinas luar kota', $appointment->rejection_reason);
    }

    // =========================================================================
    // SECTION 9 & 10: WALK-IN & SERVICE HOUR VALIDATIONS
    // =========================================================================

    public function test_walk_in_validation_strict_required_fields(): void
    {
        $this->travelTo(Carbon::parse('next Monday 10:00:00', 'Asia/Jakarta'));

        // Missing required fields
        $res1 = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
            'nama_lengkap' => '',
            'jenis_kelamin' => '',
            'alamat' => '',
            'jenis_identitas' => '',
            'nomor_identitas' => '',
            'telepon' => '',
            'email' => 'tamu@example.com',
            'instansi' => '',
            'jabatan' => '',
            'layanan_id' => '',
            'pegawai_id' => '',
            'catatan' => 'Konsultasi layanan.',
        ]);
        $res1->assertSessionHasErrors([
            'nama_lengkap',
            'jenis_kelamin',
            'alamat',
            'jenis_identitas',
            'nomor_identitas',
            'telepon',
            'instansi',
            'jabatan',
            'layanan_id',
        ]);
    }

    public function test_walk_in_respects_dynamic_service_hours(): void
    {
        Storage::fake('assignment-letters');

        // 1. Friday is inactive by default -> Rejected
        $this->travelTo(Carbon::parse('next Friday 10:00:00', 'Asia/Jakarta'));
        $resFriday = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
            'registration_key' => (string) Str::uuid(),
            'nama_lengkap' => 'Pengunjung Jumat',
            'jenis_kelamin' => 'L',
            'alamat' => 'Jl. Sudirman No. 1',
            'jenis_identitas' => 'NIK',
            'nomor_identitas' => '3171012345678901',
            'telepon' => '081234567890',
            'email' => 'tamu@example.com',
            'instansi' => 'Kemdikbud',
            'jabatan' => 'Staff',
            'layanan_id' => $this->service->id,
            'catatan' => 'Konsultasi layanan.',
            'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
        ]);
        $resFriday->assertRedirect(route('guestbook.create'));
        $resFriday->assertSessionHas('error');

        // 2. Monday outside operational hours (07:30 WIB) -> Rejected
        $this->travelTo(Carbon::parse('next Monday 07:30:00', 'Asia/Jakarta'));
        $resEarly = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
            'registration_key' => (string) Str::uuid(),
            'nama_lengkap' => 'Pengunjung Pagi',
            'jenis_kelamin' => 'L',
            'alamat' => 'Jl. Sudirman No. 1',
            'jenis_identitas' => 'NIK',
            'nomor_identitas' => '3171012345678901',
            'telepon' => '081234567890',
            'email' => 'tamu@example.com',
            'instansi' => 'Kemdikbud',
            'jabatan' => 'Staff',
            'layanan_id' => $this->service->id,
            'catatan' => 'Konsultasi layanan.',
            'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
        ]);
        $resEarly->assertRedirect(route('guestbook.create'));
        $resEarly->assertSessionHas('error');

        // 3. Monday within operational hours (10:00 WIB) -> Allowed
        $this->travelTo(Carbon::parse('next Monday 10:00:00', 'Asia/Jakarta'));
        StaffAttendance::factory()->create(['staff_id' => $this->staffA->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);
        presentServiceTeam($this->service);
        $resValid = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
            'registration_key' => (string) Str::uuid(),
            'nama_lengkap' => 'Pengunjung Sah',
            'jenis_kelamin' => 'L',
            'alamat' => 'Jl. Sudirman No. 1',
            'jenis_identitas' => 'NIK',
            'nomor_identitas' => '3171012345678901',
            'telepon' => '081234567890',
            'email' => 'tamu@example.com',
            'instansi' => 'Kemdikbud',
            'jabatan' => 'Staff',
            'layanan_id' => $this->service->id,
            'catatan' => 'Konsultasi layanan.',
            'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
        ]);
        $resValid->assertRedirect(route('guestbook.create'));
        $resValid->assertSessionHas('success');
    }

    // =========================================================================
    // SECTION 13: DASHBOARD STATS ACCURACY & ROLE SCOPING
    // =========================================================================

    public function test_dashboard_statistics_match_exact_database_records_and_scopes(): void
    {
        // Clean existing for precise counts
        Visit::query()->delete();
        Appointment::query()->delete();

        // 1. Staff A appointments
        Appointment::factory()->create(['staff_id' => $this->staffA->id, 'status' => AppointmentStatus::PENDING->value, 'scheduled_at' => now()]);
        Appointment::factory()->create(['staff_id' => $this->staffA->id, 'status' => AppointmentStatus::APPROVED->value, 'scheduled_at' => now()]);
        Appointment::factory()->create(['staff_id' => $this->staffA->id, 'status' => AppointmentStatus::REJECTED->value, 'scheduled_at' => now()]);

        // 2. Staff B appointments
        Appointment::factory()->create(['staff_id' => $this->staffB->id, 'status' => AppointmentStatus::PENDING->value, 'scheduled_at' => now()]);
        Appointment::factory()->create(['staff_id' => $this->staffB->id, 'status' => AppointmentStatus::REJECTED->value, 'scheduled_at' => now()]);

        // 3. Staff A visits
        Visit::factory()->create(['staff_id' => $this->staffA->id, 'visit_source' => 'Walk-in', 'visit_status' => VisitStatus::CREATED->value, 'arrived_at' => now()]);
        Visit::factory()->create(['staff_id' => $this->staffA->id, 'visit_source' => 'Walk-in', 'visit_status' => VisitStatus::IN_SERVICE->value, 'arrived_at' => now()]);
        Visit::factory()->create(['staff_id' => $this->staffA->id, 'visit_source' => 'Walk-in', 'visit_status' => VisitStatus::COMPLETED->value, 'arrived_at' => now(), 'completed_at' => now()]);

        // 4. Staff B visits
        Visit::factory()->create(['staff_id' => $this->staffB->id, 'visit_source' => 'Walk-in', 'visit_status' => VisitStatus::COMPLETED->value, 'arrived_at' => now(), 'completed_at' => now()]);

        // Check Admin Dashboard (Universal)
        $this->actingAs($this->admin);
        $resAdmin = $this->get(route('dashboard'))->assertOk();
        $resAdmin->assertInertia(fn ($page) => $page
            ->where('summary.total_visits', 4)
            ->where('summary.total_appointments', 5)
            ->where('summary.completed', 2)
            ->where('summary.in_service', 1)
            ->where('summary.rejected', 2)
        );

        // Check Staff A Dashboard (Scoped to Staff A)
        $this->actingAs($this->staffUserA);
        $resStaffA = $this->get(route('dashboard'))->assertOk();
        $resStaffA->assertInertia(fn ($page) => $page
            ->where('summary.total_visits', 3)
            ->where('summary.total_appointments', 3)
            ->where('summary.completed', 1)
            ->where('summary.in_service', 1)
            ->where('summary.rejected', 1)
        );
    }

    // =========================================================================
    // SECTION 10 & 14: AUTH, USER DELETE CONFIRMATION & RBAC
    // =========================================================================

    public function test_user_deletion_requires_correct_password_confirmation(): void
    {
        $userToDelete = User::factory()->create([
            'password' => Hash::make('TargetPassword123!'),
        ]);

        $this->actingAs($userToDelete);

        // 1. Wrong password -> Fails
        $responseWrong = $this->delete(route('profile.destroy'), [
            'password' => 'WrongPassword!',
        ]);
        $responseWrong->assertSessionHasErrors('password');
        $this->assertDatabaseHas('users', ['id' => $userToDelete->id]);

        // 2. Correct password -> Succeeds
        $responseCorrect = $this->delete(route('profile.destroy'), [
            'password' => 'TargetPassword123!',
        ]);
        $responseCorrect->assertRedirect('/');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $userToDelete->id]);
    }
}
