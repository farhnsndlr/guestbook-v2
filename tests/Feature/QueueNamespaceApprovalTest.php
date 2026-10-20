<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Services\QueueNamespaceApprovalService;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use App\Services\ServiceTicketIssuer;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
});

function approvalSource(Service $service, string $type = 'visit'): Visit|Appointment
{
    $team = Team::factory()->create();
    $staff = Staff::factory()->create(['user_id' => null]);
    app(TeamManagementService::class)->mapService($team, $service);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);
    $model = $type === 'visit' ? Visit::class : Appointment::class;

    return $model::factory()->create([
        'service_id' => $service->id, 'staff_id' => $staff->id, 'team_id' => $team->id,
        'assigned_by' => User::factory()->create()->id, 'assigned_at' => now(),
        'ticket_number' => null,
        'ticket_lifecycle_version' => 1,
    ]);
}

function approvalActor(): User
{
    $actor = User::factory()->create();
    $actor->assignRole(RoleName::ADMINISTRATOR->value);

    return $actor;
}

test('approving a proven empty namespace unblocks issuance and stays idempotent', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $source = approvalSource($service);
    $actor = approvalActor();
    $date = app(ServiceAvailabilityService::class)->visitOperationalDate($source);

    $approval = app(QueueNamespaceApprovalService::class);
    expect($approval->approve($service, $date, 'walk_in', 0, $actor)['status'])->toBe('created')
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(0);

    $ticket = DB::transaction(fn () => app(ServiceTicketIssuer::class)->issue($source))['ticket_number'];
    expect($ticket)->toBe('WT-01')
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);

    expect($approval->approve($service, $date, 'walk_in', 1, $actor)['status'])->toBe('unchanged')
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);
});

test('approval never moves a counter backwards', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $actor = approvalActor();
    DB::table('service_queue_counters')->insert([
        'service_id' => $service->id, 'queue_date' => '2026-10-21', 'queue_type' => 'walk_in', 'last_number' => 5,
    ]);

    expect(fn () => app(QueueNamespaceApprovalService::class)->approve($service, '2026-10-21', 'walk_in', 4, $actor))
        ->toThrow(ValidationException::class);
    expect(DB::table('service_queue_counters')->value('last_number'))->toBe(5);
});

test('approval refuses a baseline below already issued numbers', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $source = approvalSource($service);
    $actor = approvalActor();
    $date = app(ServiceAvailabilityService::class)->visitOperationalDate($source);

    DB::table('service_queue_counters')->insert([
        'service_id' => $service->id, 'queue_date' => $date, 'queue_type' => 'walk_in', 'last_number' => 0,
    ]);
    DB::transaction(fn () => app(ServiceTicketIssuer::class)->issue($source));

    expect(fn () => app(QueueNamespaceApprovalService::class)->approve($service, $date, 'walk_in', 0, $actor))
        ->toThrow(ValidationException::class);
    expect(DB::table('service_queue_counters')->value('last_number'))->toBe(1);
});

test('approval can reserve ordinals by raising the high-water mark', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $actor = approvalActor();

    $result = app(QueueNamespaceApprovalService::class)->approve($service, '2026-10-21', 'walk_in', 7, $actor);
    expect($result['status'])->toBe('created')->and($result['last_number'])->toBe(7);
    expect(DB::table('service_queue_counters')->value('last_number'))->toBe(7);
});

test('approval rejects an unknown queue type and writes an audit entry on success', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $actor = approvalActor();

    expect(fn () => app(QueueNamespaceApprovalService::class)->approve($service, '2026-10-21', 'phone', 0, $actor))
        ->toThrow(InvalidArgumentException::class);

    Log::spy();
    app(QueueNamespaceApprovalService::class)->approve($service, '2026-10-21', 'walk_in', 0, $actor);
    Log::shouldHaveReceived('info')->withArgs(fn (string $message): bool => $message === 'queue_namespace.approved');
});

test('a non administrator cannot approve a namespace baseline', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $actor = User::factory()->create();

    expect(fn () => app(QueueNamespaceApprovalService::class)->approve($service, '2026-10-21', 'walk_in', 0, $actor))
        ->toThrow(InvalidArgumentException::class);
    expect(DB::table('service_queue_counters')->count())->toBe(0);
});

test('operator command approves a namespace and records the approver', function (): void {
    $service = Service::factory()->create(['code' => 'BEASISWA', 'queue_prefix' => 'B']);
    $actor = approvalActor();

    $this->artisan('queue:approve-namespace', [
        'service' => 'BEASISWA', 'date' => '2026-10-21', 'type' => 'walk_in',
        'baseline' => 0, '--actor' => $actor->email,
    ])->assertExitCode(0);

    expect(DB::table('service_queue_counters')->where('service_id', $service->id)->value('last_number'))->toBe(0);

    $this->artisan('queue:approve-namespace', [
        'service' => 'BEASISWA', 'date' => '2026-10-21', 'type' => 'walk_in',
        'baseline' => 0, '--actor' => $actor->email,
    ])->assertExitCode(0);

    $this->artisan('queue:approve-namespace', [
        'service' => 'BEASISWA', 'date' => '2026-10-21', 'type' => 'walk_in',
        'baseline' => 1,
    ])->assertExitCode(1);
});
