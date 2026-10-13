<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\HistoryService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\VisitQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->teamIt = Team::factory()->create([
        'code' => 'TI',
        'name' => 'Tim Teknologi Informasi',
        'is_active' => true,
    ]);

    $this->teamHrd = Team::factory()->create([
        'code' => 'SDM',
        'name' => 'Tim Sumber Daya Manusia',
        'is_active' => true,
    ]);

    $this->serviceIt = Service::factory()->create([
        'name' => 'Konsultasi IT',
        'is_active' => true,
    ]);
    $this->serviceIt->teams()->attach($this->teamIt->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);

    $this->visitor = Visitor::factory()->create();
});

test('walk-in generates format A-KODE_TIM-2DIGIT with zero-padding', function () {
    $service = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');
    $visit1 = $service->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    expect($visit1->ticket_number)->toBe('A-TI-01')
        ->and($visit1->queueLabel())->toBe('A-TI-01')
        ->and($visit1->queue_number)->toBe(1);

    $visit2 = $service->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    expect($visit2->ticket_number)->toBe('A-TI-02')
        ->and($visit2->queueLabel())->toBe('A-TI-02')
        ->and($visit2->queue_number)->toBe(2);
});

test('appointment generates format B-KODE_TIM-2DIGIT with zero-padding', function () {
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'scheduled_at' => '2026-10-13 10:00:00',
        'status' => 'Pending',
    ]);

    $queueService = app(VisitQueueService::class);
    $ticketNumber = $queueService->issueTicketForAppointment($appointment);

    expect($ticketNumber)->toBe('B-TI-01')
        ->and($appointment->fresh()->ticket_number)->toBe('B-TI-01');

    $visit = $queueService->createForAppointment($appointment->fresh());
    expect($visit->ticket_number)->toBe('B-TI-01')
        ->and($visit->queueLabel())->toBe('B-TI-01');
});

test('counter is scoped per queue_date, queue_type, and team_code', function () {
    $service = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visitTi = $service->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    $visitSdm = $service->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamHrd->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    expect($visitTi->ticket_number)->toBe('A-TI-01')
        ->and($visitSdm->ticket_number)->toBe('A-SDM-01');

    // Appointment on same day for TI also starts at 01
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'scheduled_at' => '2026-10-13 14:00:00',
        'status' => 'Pending',
    ]);
    $appointmentTicket = $service->issueTicketForAppointment($appointment);
    expect($appointmentTicket)->toBe('B-TI-01');
});

test('throws overflow exception when ticket sequence exceeds 99', function () {
    $service = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    DB::table('visit_queue_counters')->insert([
        'queue_date' => '2026-10-13',
        'queue_type' => 'walk_in',
        'team_code' => 'TI',
        'last_number' => 99,
    ]);

    expect(fn () => $service->next($time, 'walk_in', $this->teamIt))
        ->toThrow(OverflowException::class, 'Kapasitas nomor tiket untuk tim TI pada tanggal 2026-10-13 telah mencapai batas maksimum (99).');
});

test('ticket number remains stable when reassigned to another team', function () {
    $service = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit = $service->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    expect($visit->ticket_number)->toBe('A-TI-01');

    $staffHrd = Staff::factory()->create();
    $this->teamHrd->staff()->attach($staffHrd, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $this->teamHrd->services()->attach($this->serviceIt, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);
    TeamAttendance::factory()->create([
        'team_id' => $this->teamHrd->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $actor = User::factory()->create();
    $actor->assignRole(RoleName::ADMINISTRATOR->value);

    $assignmentService = app(MeetingAssignmentService::class);
    $assignmentService->assign($visit, $this->teamHrd, $staffHrd, $actor, 'Peralihan urusan');

    $visit->refresh();
    expect($visit->team_id)->toBe($this->teamHrd->id)
        ->and($visit->ticket_number)->toBe('A-TI-01')
        ->and($visit->queueLabel())->toBe('A-TI-01');
});

test('approval workflow issues ticket number for appointment', function () {
    $staff = Staff::factory()->create();
    $this->teamIt->staff()->attach($staff, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'staff_id' => $staff->id,
        'assigned_at' => now(),
        'scheduled_at' => '2026-10-13 11:00:00',
        'status' => 'Pending',
    ]);

    expect($appointment->ticket_number)->toBeNull();

    $workflowService = app(AppointmentWorkflowService::class);
    $workflowService->approve($appointment, 'Disetujui');

    $appointment->refresh();
    expect($appointment->status)->toBe('Approved')
        ->and($appointment->ticket_number)->toBe('B-TI-01');
});

test('history service formats ticket number reference correctly', function () {
    $queueService = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Completed',
    ], $time);

    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);
    $historyService = app(HistoryService::class);
    $result = $historyService->paginate($user, ['type' => 'visit']);

    $firstItem = collect($result->items())->firstWhere('id', $visit->id);
    expect($firstItem)->not->toBeNull()
        ->and($firstItem['reference'])->toBe('A-TI-01');
});

test('queue controller index provides ticket number in queue items', function () {
    $queueService = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($user)->get(route('queues.index', ['date' => '2026-10-13']));
    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('queues/index')
        ->has('queues.data', 1)
        ->where('queues.data.0.number', 'A-TI-01')
    );
});

test('guestbook controller store sets ticket_number in flash session', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
    Storage::fake('assignment-letters');

    TeamAttendance::factory()->create([
        'team_id' => $this->teamIt->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $this->teamIt->staff()->attach($staff, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $staff->services()->attach($this->serviceIt->id);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => StaffAttendanceStatus::Present,
    ]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Budi Santoso',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Merdeka No. 10 Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670001',
        'telepon' => '081234567890',
        'email' => 'budi.santoso@example.com',
        'instansi' => 'PT Maju Bersama',
        'jabatan' => 'Staff IT',
        'layanan_id' => $this->serviceIt->id,
        'catatan' => 'Konsultasi perangkat keras',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $guestbookVisit = session('guestbookVisit');
    expect($guestbookVisit)->toBeArray()
        ->and($guestbookVisit['ticket_number'])->toBe('A-TI-01');
});

test('guestbook handles overflow exception with user error and rolls back transaction', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
    Storage::fake('assignment-letters');

    TeamAttendance::factory()->create([
        'team_id' => $this->teamIt->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $this->teamIt->staff()->attach($staff, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    $staff->services()->attach($this->serviceIt->id);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => StaffAttendanceStatus::Present,
    ]);

    DB::table('visit_queue_counters')->insert([
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'queue_type' => 'walk_in',
        'team_code' => 'TI',
        'last_number' => 99,
    ]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'nama_lengkap' => 'Budi Santoso',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Merdeka No. 10 Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345670001',
        'telepon' => '081234567890',
        'email' => 'budi.santoso@example.com',
        'instansi' => 'PT Maju Bersama',
        'jabatan' => 'Staff IT',
        'layanan_id' => $this->serviceIt->id,
        'catatan' => 'Konsultasi perangkat keras',
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $response->assertSessionHas('error');
    expect(session('error'))->toContain('telah mencapai batas maksimum (99)')
        ->and(Visit::count())->toBe(0);
});

test('atomic numbering preserves isolation without duplicates under interleaved calls', function () {
    $service = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $resultsTi = [];
    $resultsSdm = [];

    for ($i = 0; $i < 5; $i++) {
        $ti = $service->next($time, 'walk_in', $this->teamIt);
        $sdm = $service->next($time, 'walk_in', $this->teamHrd);

        $resultsTi[] = $ti['ticket_number'];
        $resultsSdm[] = $sdm['ticket_number'];
    }

    expect($resultsTi)->toBe(['A-TI-01', 'A-TI-02', 'A-TI-03', 'A-TI-04', 'A-TI-05'])
        ->and($resultsSdm)->toBe(['A-SDM-01', 'A-SDM-02', 'A-SDM-03', 'A-SDM-04', 'A-SDM-05'])
        ->and(array_unique($resultsTi))->toHaveCount(5)
        ->and(array_unique($resultsSdm))->toHaveCount(5);
});
