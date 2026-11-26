<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use App\Services\VisitWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->actor = User::factory()->create();
    $this->actor->assignRole(RoleName::ADMINISTRATOR->value);
    $this->service = Service::factory()->create();
    $this->staff = Staff::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->services()->attach($this->service, ['id' => Str::uuid(), 'is_active' => true]);
    $this->team->staff()->attach($this->staff, ['id' => Str::uuid(), 'is_active' => true]);
});

test('visit assignment requires presence on operational date but appointment does not', function (bool $queueDate) {
    $this->travelTo(Carbon::parse('2026-09-10 01:00:00', 'Asia/Jakarta'));
    $visit = Visit::factory()->create(['service_id' => $this->service, 'staff_id' => null,
        'queue_date' => $queueDate ? '2026-09-10' : null, 'arrived_at' => '2026-09-09 18:00:00']);
    $assignments = app(MeetingAssignmentService::class);
    expect(fn () => $assignments->assign($visit, $this->team, $this->staff, $this->actor))->toThrow(InvalidArgumentException::class);
    $appointment = Appointment::factory()->create(['service_id' => $this->service, 'staff_id' => null]);
    $assignments->assign($appointment, $this->team, $this->staff, $this->actor);
    TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-09-10', 'status' => 'present']);
    $assignments->assign($visit, $this->team, $this->staff, $this->actor);
    expect($visit->fresh()->team_id)->toBe($this->team->id);
})->with([true, false]);

test('absence blocks service start but does not stop service already in progress', function () {
    $attendance = TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-09-10', 'status' => 'present']);
    $visit = Visit::factory()->create(['service_id' => $this->service, 'staff_id' => null, 'queue_date' => '2026-09-10', 'visit_status' => 'Verified']);
    app(MeetingAssignmentService::class)->assign($visit, $this->team, $this->staff, $this->actor);
    $attendance->update(['status' => 'absent']);
    expect(fn () => app(VisitWorkflowService::class)->startService($visit))->toThrow(InvalidArgumentException::class);
    expect($visit->fresh()->started_at)->toBeNull();
    $this->actingAs($this->actor)->get(route('visits.show', $visit))->assertInertia(fn (Assert $page) => $page
        ->where('availability_warning', 'Tim tidak tersedia pada tanggal kunjungan.')
        ->where('transitions.can_start_service', false));
    $attendance->update(['status' => 'present']);
    app(VisitWorkflowService::class)->startService($visit);
    $attendance->update(['status' => 'absent']);
    app(VisitWorkflowService::class)->complete($visit);
    expect($visit->fresh()->visit_status)->toBe('Completed');
});

test('public submit rechecks availability under ordered team locks before writing', function () {
    Storage::fake('assignment-letters');
    $this->travelTo(Carbon::parse('2026-09-10 10:00:00', 'Asia/Jakarta'));
    $attendance = TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-09-10', 'status' => 'present']);
    $this->get(route('guestbook.create'))->assertInertia(fn (Assert $page) => $page->has('services', 1));
    $attendance->update(['status' => 'absent']);
    $availability = Mockery::mock(ServiceAvailabilityService::class)->makePartial();
    $availability->shouldReceive('lockTeams')->once()->with([$this->team->id])->andReturnUsing(function (array $ids) {
        expect(DB::transactionLevel())->toBeGreaterThan(0);

        return (new ServiceAvailabilityService)->lockTeams($ids);
    });
    app()->instance(ServiceAvailabilityService::class, $availability);
    $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Pengunjung', 'jenis_kelamin' => 'L', 'alamat' => 'Jakarta',
        'jenis_identitas' => 'NIK', 'nomor_identitas' => '3171000000000001', 'telepon' => '081200000001',
        'email' => 'guest@example.test', 'instansi' => 'Instansi', 'jabatan' => 'Tamu', 'layanan_id' => $this->service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ])->assertSessionHas('error', 'Layanan kunjungan langsung saat ini tidak tersedia.');
    expect(Visit::count())->toBe(0);
    expect(Visitor::count())->toBe(0);
});

test('public services expose only available service allowlist', function () {
    TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);
    Service::factory()->create();
    $this->get(route('guestbook.create'))->assertInertia(fn (Assert $page) => $page
        ->has('services', 1)->where('services.0', $this->service->only(['id', 'code', 'name']))->missing('teams')->missing('staff'));
});

test('dashboard attendance summary is internal admin and front office only', function (string $role) {
    $this->actor->syncRoles([$role]);
    $this->actingAs($this->actor)->get(route('dashboard'))->assertInertia(function (Assert $page) use ($role) {
        $page->missing('today_attendance');
        if ($role === RoleName::STAFF->value) {
            $page->missing('team_attendance_summary');
        } else {
            $page->where('team_attendance_summary.unrecorded_count', 1);
        }
    });
})->with([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::STAFF->value]);
