<?php

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Services\ServiceAvailabilityService;
use App\Services\ServiceTicketIssuer;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
});

function issuanceFixture(Service $service, string $type = 'visit'): Visit|Appointment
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

function approveTestNamespace(Visit|Appointment $source, int $lastNumber = 0): void
{
    DB::table('service_queue_counters')->insert([
        'service_id' => $source->service_id,
        'queue_date' => $source instanceof Appointment ? $source->scheduled_at->timezone('Asia/Jakarta')->toDateString() : app(ServiceAvailabilityService::class)->visitOperationalDate($source),
        'queue_type' => $source instanceof Appointment ? 'appointment' : 'walk_in', 'last_number' => $lastNumber,
    ]);
}

test('empty namespace auto-provisions and issuance still requires an official assignment', function (): void {
    $source = issuanceFixture(Service::factory()->create(['queue_prefix' => 'T']));

    $source->update(['assigned_at' => null]);
    expect(fn () => DB::transaction(fn () => app(ServiceTicketIssuer::class)->issue($source)))
        ->toThrow(LogicException::class, 'assignment');
    expect(DB::table('service_queue_counters')->count())->toBe(0)
        ->and(DB::table('service_ticket_issuances')->count())->toBe(0);

    $source->update(['assigned_at' => now()]);
    $ticket = DB::transaction(fn () => app(ServiceTicketIssuer::class)->issue($source))['ticket_number'];
    expect($ticket)->toBe('WT-01')
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);
});

test('service namespace shares numbers across handler teams with immutable issuance snapshots', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $first = issuanceFixture($service);
    $second = issuanceFixture($service);
    approveTestNamespace($first);
    $issuer = app(ServiceTicketIssuer::class);
    $a = DB::transaction(fn () => $issuer->issue($first));
    $b = DB::transaction(fn () => $issuer->issue($second));
    expect($a['ticket_number'])->toBe('WT-01')
        ->and($b['ticket_number'])->toBe('WT-02')
        ->and($a['issued_team_id'])->toBe($first->team_id)
        ->and($b['issued_team_id'])->toBe($second->team_id);
    expect(DB::table('service_ticket_issuances')->count())->toBe(2);
    expect(DB::transaction(fn () => $issuer->issue($first))['ticket_number'])->toBe($a['ticket_number'])
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(2);
});

test('capacity and transaction failures preserve counter and registry', function (): void {
    $source = issuanceFixture(Service::factory()->create(['queue_prefix' => 'T']));
    approveTestNamespace($source, 99);
    expect(fn () => DB::transaction(fn () => app(ServiceTicketIssuer::class)->issue($source)))->toThrow(ValidationException::class);
    DB::table('service_queue_counters')->update(['last_number' => 0]);
    expect(function () use ($source): void {
        DB::transaction(function () use ($source): void {
            app(ServiceTicketIssuer::class)->issue($source);
            throw new RuntimeException('rollback');
        });
    })->toThrow(RuntimeException::class);
    expect(DB::table('service_ticket_issuances')->count())->toBe(0)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(0);
});
