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
use App\Services\AppointmentWorkflowService;
use App\Services\HistoryService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\VisitQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        'queue_prefix' => 'IT',
        'is_active' => true,
    ]);
    $this->serviceIt->teams()->attach($this->teamIt->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);

    $this->staffIt = Staff::factory()->create([
        'user_id' => User::factory()->create()->id,
        'is_active' => true,
    ]);
    $this->teamIt->staff()->attach($this->staffIt->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    TeamAttendance::factory()->create([
        'team_id' => $this->teamIt->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $this->actor = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $this->visitor = Visitor::factory()->create();
});

test('walk-in generates format A-KODE_TIM-2DIGIT with zero-padding', function () {
    $queueService = app(VisitQueueService::class);
    $assignmentService = app(MeetingAssignmentService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit1 = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    expect($visit1->ticket_number)->toBeNull();

    $assignmentService->assign($visit1, $this->teamIt, $this->staffIt, $this->actor);
    $visit1->refresh();

    expect($visit1->ticket_number)->toBe('WIT-01')
        ->and($visit1->queueLabel())->toBe('WIT-01')
        ->and($visit1->queue_number)->toBe(1);

    $visit2 = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    $assignmentService->assign($visit2, $this->teamIt, $this->staffIt, $this->actor);
    $visit2->refresh();

    expect($visit2->ticket_number)->toBe('WIT-02')
        ->and($visit2->queueLabel())->toBe('WIT-02')
        ->and($visit2->queue_number)->toBe(2);
});

test('appointment generates format B-KODE_TIM-2DIGIT with zero-padding', function () {
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'staff_id' => $this->staffIt->id,
        'assigned_by' => $this->actor->id,
        'assigned_at' => now(),
        'scheduled_at' => '2026-10-13 10:00:00',
        'status' => 'Pending',
        'ticket_lifecycle_version' => 1,
    ]);

    $queueService = app(VisitQueueService::class);
    $ticketNumber = $queueService->issueTicketForAppointment($appointment);

    expect($ticketNumber)->toBe('AIT-01')
        ->and($appointment->fresh()->ticket_number)->toBe('AIT-01');

    $visit = $queueService->createForAppointment($appointment->fresh());
    expect($visit->ticket_number)->toBe('AIT-01')
        ->and($visit->queueLabel())->toBe('AIT-01');
});

test('counter is scoped per queue_date, queue_type, and team_code', function () {
    $queueService = app(VisitQueueService::class);
    $assignmentService = app(MeetingAssignmentService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $serviceHrd = Service::factory()->create([
        'name' => 'Konsultasi SDM',
        'queue_prefix' => 'SM',
        'is_active' => true,
    ]);
    $serviceHrd->teams()->attach($this->teamHrd->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);
    $staffHrd = Staff::factory()->create(['user_id' => User::factory()->create()->id, 'is_active' => true]);
    $this->teamHrd->staff()->attach($staffHrd->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    TeamAttendance::factory()->create([
        'team_id' => $this->teamHrd->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visitTi = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    $assignmentService->assign($visitTi, $this->teamIt, $this->staffIt, $this->actor);

    $visitSdm = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $serviceHrd->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    $assignmentService->assign($visitSdm, $this->teamHrd, $staffHrd, $this->actor);

    expect($visitTi->fresh()->ticket_number)->toBe('WIT-01')
        ->and($visitSdm->fresh()->ticket_number)->toBe('WSM-01');

    // Appointment on same day for IT also starts at 01
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'staff_id' => $this->staffIt->id,
        'assigned_by' => $this->actor->id,
        'assigned_at' => now(),
        'scheduled_at' => '2026-10-13 14:00:00',
        'status' => 'Pending',
        'ticket_lifecycle_version' => 1,
    ]);
    $appointmentTicket = $queueService->issueTicketForAppointment($appointment);
    expect($appointmentTicket)->toBe('AIT-01');
});

test('throws overflow exception when ticket sequence exceeds 99', function () {
    $queueService = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    expect(fn () => $queueService->next($time, 'walk_in', $this->teamIt))
        ->toThrow(LogicException::class, 'Team allocator retired. Use official assignment and ServiceTicketIssuer.');

    DB::table('service_queue_counters')->insert([
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'queue_type' => 'walk_in',
        'service_id' => $this->serviceIt->id,
        'last_number' => 99,
    ]);

    $visit = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);

    expect(fn () => app(MeetingAssignmentService::class)->assign($visit, $this->teamIt, $this->staffIt, $this->actor))
        ->toThrow(ValidationException::class, 'Kapasitas nomor antrean layanan pada tanggal ini telah mencapai batas maksimum (99).');
});

test('ticket number remains stable when reassigned to another team', function () {
    $queueService = app(VisitQueueService::class);
    $assignmentService = app(MeetingAssignmentService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    $assignmentService->assign($visit, $this->teamIt, $this->staffIt, $this->actor);

    expect($visit->fresh()->ticket_number)->toBe('WIT-01');

    $staffHrd = Staff::factory()->create(['user_id' => User::factory()->create()->id, 'is_active' => true]);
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

    $assignmentService->assign($visit->fresh(), $this->teamHrd, $staffHrd, $this->actor, 'Peralihan urusan');

    $visit->refresh();
    expect($visit->team_id)->toBe($this->teamHrd->id)
        ->and($visit->ticket_number)->toBe('WIT-01')
        ->and($visit->queueLabel())->toBe('WIT-01');
});

test('approval workflow issues ticket number for appointment', function () {
    Storage::fake('assignment-letters');

    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'team_id' => $this->teamIt->id,
        'staff_id' => $this->staffIt->id,
        'assigned_by' => $this->actor->id,
        'assigned_at' => now(),
        'scheduled_at' => '2026-10-13 11:00:00',
        'status' => 'Pending',
        'ticket_lifecycle_version' => 1,
    ]);

    $path = "assignment-letters/appt-ticket-{$appointment->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    expect($appointment->ticket_number)->toBeNull();

    $workflowService = app(AppointmentWorkflowService::class);
    $workflowService->approve($appointment, 'Disetujui', $this->actor);

    $appointment->refresh();
    expect($appointment->status)->toBe('Approved')
        ->and($appointment->ticket_number)->toBe('AIT-01');
});

test('history service formats ticket number reference correctly', function () {
    $queueService = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    app(MeetingAssignmentService::class)->assign($visit, $this->teamIt, $this->staffIt, $this->actor);
    $visit->update(['visit_status' => 'Completed']);

    $historyService = app(HistoryService::class);
    $result = $historyService->paginate($this->actor, ['type' => 'visit']);

    $firstItem = collect($result->items())->firstWhere('id', $visit->id);
    expect($firstItem)->not->toBeNull()
        ->and($firstItem['reference'])->toBe('WIT-01');
});

test('queue controller index provides ticket number in queue items', function () {
    $queueService = app(VisitQueueService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $visit = $queueService->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->serviceIt->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ], $time);
    app(MeetingAssignmentService::class)->assign($visit, $this->teamIt, $this->staffIt, $this->actor);

    $response = $this->actingAs($this->actor)->get(route('queues.index', [
        'date' => now('Asia/Jakarta')->toDateString(),
    ]));
    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('queues/index')
        ->has('queues.data', 1)
        ->where('queues.data.0.number', 'WIT-01')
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

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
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
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $guestbookVisit = session('guestbookVisit');
    expect($guestbookVisit)->toBeArray()
        ->and($guestbookVisit['registration_status'])->toBe('waiting_pic')
        ->and($guestbookVisit['ticket_number'])->toBeNull()
        ->and($guestbookVisit['registration_reference'])->not->toBeNull();
});

test('guestbook handles overflow exception with user error and rolls back transaction', function () {
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
    Storage::fake('assignment-letters');

    TeamAttendance::factory()->create([
        'team_id' => $this->teamIt->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    DB::table('service_queue_counters')->insert([
        'queue_date' => now('Asia/Jakarta')->toDateString(),
        'queue_type' => 'walk_in',
        'service_id' => $this->serviceIt->id,
        'last_number' => 99,
    ]);

    $response = $this->from(route('guestbook.create'))->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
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
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect(route('guestbook.create'));
    $visit = Visit::sole();

    $assignResponse = $this->actingAs($this->actor)
        ->from(route('visits.show', $visit))
        ->put(route('visits.assignment.update', $visit), [
            'team_id' => $this->teamIt->id,
            'staff_id' => $this->staffIt->id,
        ]);

    $assignResponse->assertRedirect(route('visits.show', $visit))
        ->assertSessionHasErrors('staff_id');
    expect($visit->fresh()->ticket_number)->toBeNull()
        ->and(DB::table('service_ticket_issuances')->count())->toBe(0);
});

test('atomic numbering preserves isolation without duplicates under interleaved calls', function () {
    $queueService = app(VisitQueueService::class);
    $assignmentService = app(MeetingAssignmentService::class);
    $time = CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Jakarta');

    $serviceHrd = Service::factory()->create([
        'name' => 'Konsultasi SDM',
        'queue_prefix' => 'SM',
        'is_active' => true,
    ]);
    $serviceHrd->teams()->attach($this->teamHrd->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
    ]);
    $staffHrd = Staff::factory()->create(['user_id' => User::factory()->create()->id, 'is_active' => true]);
    $this->teamHrd->staff()->attach($staffHrd->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
    TeamAttendance::factory()->create([
        'team_id' => $this->teamHrd->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $resultsIt = [];
    $resultsSdm = [];

    for ($i = 0; $i < 5; $i++) {
        $visitIt = $queueService->create([
            'visitor_id' => $this->visitor->id,
            'service_id' => $this->serviceIt->id,
            'visit_source' => 'Walk-in',
            'visit_status' => 'Created',
        ], $time);
        $assignmentService->assign($visitIt, $this->teamIt, $this->staffIt, $this->actor);

        $visitSdm = $queueService->create([
            'visitor_id' => $this->visitor->id,
            'service_id' => $serviceHrd->id,
            'visit_source' => 'Walk-in',
            'visit_status' => 'Created',
        ], $time);
        $assignmentService->assign($visitSdm, $this->teamHrd, $staffHrd, $this->actor);

        $resultsIt[] = $visitIt->fresh()->ticket_number;
        $resultsSdm[] = $visitSdm->fresh()->ticket_number;
    }

    expect($resultsIt)->toBe(['WIT-01', 'WIT-02', 'WIT-03', 'WIT-04', 'WIT-05'])
        ->and($resultsSdm)->toBe(['WSM-01', 'WSM-02', 'WSM-03', 'WSM-04', 'WSM-05'])
        ->and(array_unique($resultsIt))->toHaveCount(5)
        ->and(array_unique($resultsSdm))->toHaveCount(5);
});
