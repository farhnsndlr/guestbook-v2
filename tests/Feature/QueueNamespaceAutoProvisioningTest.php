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
use App\Services\QueueNamespaceApprovalService;
use App\Services\RbacService;
use App\Services\ServiceTicketIssuer;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use App\Services\VisitQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    app(RbacService::class)->syncRolesAndPermissions();

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->service = Service::factory()->create(['queue_prefix' => 'T', 'is_active' => true]);
    $this->team = Team::factory()->create(['is_active' => true]);
    app(TeamManagementService::class)->mapService($this->team, $this->service);
    $this->service->owner_team_id = $this->team->id;
    $this->service->save();

    $this->staff = Staff::factory()->create(['user_id' => null, 'is_active' => true]);
    app(TeamManagementService::class)->addMember($this->team, $this->staff);
    app(StaffAssignmentService::class)->assign($this->staff, $this->service->id);

    TeamAttendance::factory()->create([
        'team_id' => $this->team->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);
});

test('a brand new appointment date is provisioned automatically without manual approval', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-12-01 09:00:00', 'Asia/Jakarta'),
    ]);

    expect(DB::table('service_queue_counters')->count())->toBe(0);

    app(MeetingAssignmentService::class)->assign($appointment, $this->team, $this->staff, $this->frontOffice);

    $counterKey = ['queue_date' => '2026-12-01', 'queue_type' => 'appointment', 'service_id' => $this->service->id];
    $appointment->refresh();

    expect($appointment->ticket_number)->toBe('AT-01')
        ->and($appointment->queue_date?->toDateString())->toBe('2026-12-01')
        ->and($appointment->queue_number)->toBe(1)
        ->and($appointment->ticket_issuance_id)->not->toBeNull()
        ->and(DB::table('service_queue_counters')->where($counterKey)->value('last_number'))->toBe(1)
        ->and(DB::table('service_ticket_issuances')->where($counterKey)->count())->toBe(1);
});

test('two appointments on the same new date advance one shared counter', function (): void {
    $make = fn (string $time): Appointment => Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse("2026-12-01 {$time}", 'Asia/Jakarta'),
    ]);

    $first = $make('09:00:00');
    $second = $make('11:00:00');

    $assignment = app(MeetingAssignmentService::class);
    $assignment->assign($first, $this->team, $this->staff, $this->frontOffice);
    $assignment->assign($second, $this->team, $this->staff, $this->frontOffice);

    $counterKey = ['queue_date' => '2026-12-01', 'queue_type' => 'appointment', 'service_id' => $this->service->id];

    expect($first->fresh()->ticket_number)->toBe('AT-01')
        ->and($second->fresh()->ticket_number)->toBe('AT-02')
        ->and(DB::table('service_queue_counters')->where($counterKey)->value('last_number'))->toBe(2)
        ->and(DB::table('service_ticket_issuances')->where($counterKey)->count())->toBe(2);
});

test('different dates may reuse the same ordinal because namespaces are per date', function (): void {
    $make = fn (string $date): Appointment => Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse("{$date} 09:00:00", 'Asia/Jakarta'),
    ]);

    $first = $make('2026-12-01');
    $second = $make('2026-12-02');

    $assignment = app(MeetingAssignmentService::class);
    $assignment->assign($first, $this->team, $this->staff, $this->frontOffice);
    $assignment->assign($second, $this->team, $this->staff, $this->frontOffice);

    expect($first->fresh()->ticket_number)->toBe('AT-01')
        ->and($second->fresh()->ticket_number)->toBe('AT-01')
        ->and(DB::table('service_ticket_issuances')->count())->toBe(2);
});

test('an approved non-zero baseline is preserved and continues the sequence', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    app(QueueNamespaceApprovalService::class)->approve($this->service, '2026-12-07', 'appointment', 5, $admin);

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Jakarta'),
    ]);

    app(MeetingAssignmentService::class)->assign($appointment, $this->team, $this->staff, $this->frontOffice);

    $key = ['queue_date' => '2026-12-07', 'queue_type' => 'appointment', 'service_id' => $this->service->id];

    expect($appointment->fresh()->ticket_number)->toBe('AT-06')
        ->and(DB::table('service_queue_counters')->where($key)->value('last_number'))->toBe(6);
});

test('provisioning the same empty namespace twice keeps a single counter row', function (): void {
    $date = '2026-12-08';
    $key = ['queue_date' => $date, 'queue_type' => 'walk_in', 'service_id' => $this->service->id];
    $provision = fn () => DB::transaction(fn () => app(QueueNamespaceApprovalService::class)->provisionIfEmpty($this->service, $date, 'walk_in'));

    $provision();
    $provision();

    expect(DB::table('service_queue_counters')->where($key)->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->where($key)->value('last_number'))->toBe(0);
});

test('retrying issuance in an auto-provisioned namespace does not duplicate', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-12-03 09:00:00', 'Asia/Jakarta'),
    ]);

    app(MeetingAssignmentService::class)->assign($appointment, $this->team, $this->staff, $this->frontOffice);
    $snapshot = $appointment->fresh()->only(['ticket_number', 'ticket_issuance_id', 'queue_number']);

    $again = DB::transaction(fn () => app(ServiceTicketIssuer::class)->issue($appointment->fresh()));

    expect($again['ticket_number'])->toBe($snapshot['ticket_number'])
        ->and($appointment->fresh()->only(['ticket_number', 'ticket_issuance_id', 'queue_number']))->toEqual($snapshot)
        ->and(DB::table('service_ticket_issuances')->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);
});

test('walk-in on a new operational date is provisioned automatically', function (): void {
    $visit = app(VisitQueueService::class)->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'service_id' => $this->service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $this->team, $this->staff, $this->frontOffice);

    $today = now('Asia/Jakarta')->toDateString();
    $counterKey = ['queue_date' => $today, 'queue_type' => 'walk_in', 'service_id' => $this->service->id];
    $visit->refresh();

    expect($visit->ticket_number)->toBe('WT-01')
        ->and($visit->queue_date?->toDateString())->toBe($today)
        ->and(DB::table('service_queue_counters')->where($counterKey)->value('last_number'))->toBe(1);
});

test('reassignment keeps the issued number and does not create a new issuance', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'staff_id' => null,
        'team_id' => null,
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
        'scheduled_at' => CarbonImmutable::parse('2026-12-04 09:00:00', 'Asia/Jakarta'),
    ]);
    $other = Staff::factory()->create(['user_id' => null, 'is_active' => true]);
    app(TeamManagementService::class)->addMember($this->team, $other);
    app(StaffAssignmentService::class)->assign($other, $this->service->id);

    $assignment = app(MeetingAssignmentService::class);
    $assignment->assign($appointment, $this->team, $this->staff, $this->frontOffice);
    $snapshot = $appointment->fresh()->only(['ticket_number', 'ticket_issuance_id', 'queue_number']);

    $assignment->assign($appointment->fresh(), $this->team, $other, $this->frontOffice, 'Alih PIC');

    expect($appointment->fresh()->only(['ticket_number', 'ticket_issuance_id', 'queue_number']))->toEqual($snapshot)
        ->and($appointment->fresh()->staff_id)->toBe($other->id)
        ->and(DB::table('service_ticket_issuances')->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);
});

test('an empty namespace is refused when historical ticket evidence exists', function (): void {
    $date = now('Asia/Jakarta')->toDateString();

    Visit::factory()->create([
        'service_id' => $this->service->id,
        'queue_date' => $date,
        'queue_type' => 'walk_in',
        'ticket_number' => 'WT-01',
        'ticket_lifecycle_version' => null,
    ]);

    expect(fn () => DB::transaction(fn () => app(QueueNamespaceApprovalService::class)->provisionIfEmpty($this->service, $date, 'walk_in')))
        ->toThrow(ValidationException::class);
    expect(DB::table('service_queue_counters')->count())->toBe(0);
});

test('a legacy appointment without queue date still blocks automatic provisioning on its schedule date', function (): void {
    Appointment::factory()->create([
        'service_id' => $this->service->id,
        'queue_date' => null,
        'ticket_number' => 'AT-01',
        'ticket_lifecycle_version' => null,
        'scheduled_at' => CarbonImmutable::parse('2026-12-05 08:00:00', 'Asia/Jakarta'),
    ]);

    expect(fn () => DB::transaction(fn () => app(QueueNamespaceApprovalService::class)->provisionIfEmpty($this->service, '2026-12-05', 'appointment')))
        ->toThrow(ValidationException::class);
    expect(DB::table('service_queue_counters')->count())->toBe(0);
});

test('mysql concurrent issuance in a new namespace allocates distinct numbers', function (): void {
    if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'guestbook_test' || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requires isolated MySQL and pcntl.');
    }

    while (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $team = presentServiceTeam($service);
    $staff = Staff::factory()->create(['user_id' => null]);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);
    $actor = User::factory()->create();
    $date = '2026-12-20';
    $appointments = [];
    foreach (['09:00:00', '10:00:00'] as $time) {
        $appointments[] = Appointment::factory()->create([
            'service_id' => $service->id, 'staff_id' => null, 'team_id' => null,
            'ticket_number' => null, 'ticket_lifecycle_version' => 1,
            'scheduled_at' => CarbonImmutable::parse("{$date} {$time}", 'Asia/Jakarta'),
        ]);
    }

    DB::disconnect();
    $workers = [];
    $barriers = [];
    foreach ($appointments as $index => $appointment) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('fork failed');
        }
        if ($pid === 0) {
            fclose($pair[0]);
            fread($pair[1], 1);
            DB::purge();
            app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, $actor);
            DB::disconnect();
            exit(0);
        }
        fclose($pair[1]);
        $barriers[] = $pair[0];
        $workers[] = $pid;
    }
    foreach ($barriers as $barrier) {
        fwrite($barrier, 'x');
        fclose($barrier);
    }
    foreach ($workers as $pid) {
        pcntl_waitpid($pid, $status);
        expect(pcntl_wexitstatus($status))->toBe(0);
    }

    DB::purge();
    $tickets = Appointment::query()->whereNotNull('ticket_number')->orderBy('ticket_number')->pluck('ticket_number')->all();
    expect($tickets)->toBe(['AT-01', 'AT-02'])
        ->and(DB::table('service_ticket_issuances')->count())->toBe(2)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(2);
});
