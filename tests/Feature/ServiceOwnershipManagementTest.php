<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use App\Services\VisitQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->staffUser = User::factory()->create();
    $this->staffUser->assignRole(RoleName::STAFF->value);

    $this->teamA = Team::factory()->create([
        'code' => 'TEAMA',
        'name' => 'Tim Layanan A',
        'is_active' => true,
    ]);

    $this->teamB = Team::factory()->create([
        'code' => 'TEAMB',
        'name' => 'Tim Layanan B',
        'is_active' => true,
    ]);

    $this->service = Service::factory()->create([
        'name' => 'Layanan Komputer',
        'workflow_type' => ServiceWorkflowType::General,
        'queue_prefix' => 'LK',
        'is_active' => true,
    ]);

    $this->service->teams()->syncWithoutDetaching([
        $this->teamA->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);

    app(TeamManagementService::class)->mapService($this->teamB, $this->service);
    $this->service->forceFill(['owner_team_id' => $this->teamA->id])->save();

    $this->staffA = Staff::factory()->create([
        'name' => 'Staf A',
        'is_active' => true,
    ]);
    $this->teamA->staff()->attach($this->staffA->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);

    $this->staffB = Staff::factory()->create([
        'name' => 'Staf B',
        'is_active' => true,
    ]);
    $this->teamB->staff()->attach($this->staffB->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);
});

test('admin dapat membuka halaman ownership', function () {
    $response = $this->actingAs($this->admin)->get(route('service-ownership.index', ['search' => 'Komputer']));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('service-ownership/index')
        ->has('services.data')
        ->where('services.data.0.name', 'Layanan Komputer')
        ->where('services.data.0.owner_team.code', 'TEAMA')
    );
});

test('front office dan staff ditolak mengakses tata kelola ownership', function () {
    $this->actingAs($this->frontOffice)->get(route('service-ownership.index'))->assertForbidden();
    $this->actingAs($this->staffUser)->get(route('service-ownership.index'))->assertForbidden();
});

test('owner can change between existing handlers', function () {
    $response = $this->actingAs($this->admin)->put(route('service-ownership.update', $this->service), [
        'team_id' => $this->teamB->id,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    $this->service->refresh();
    expect($this->service->owner_team_id)->toBe($this->teamB->id)
        ->and($this->service->activeTeams()->count())->toBe(2);
});

test('service update tanpa team ditolak 422', function () {
    $response = $this->actingAs($this->admin)->put(route('service-ownership.update', $this->service), [
        'team_id' => null,
    ]);

    $response->assertSessionHasErrors('team_id');
});

test('staff luar team tidak valid saat update ownership', function () {
    $response = $this->actingAs($this->admin)->put(route('service-ownership.update', $this->service), [
        'team_id' => $this->teamB->id,
        'staff_ids' => [(string) Str::uuid()], // random non-existent staff
    ]);

    $response->assertSessionHasErrors('staff_ids');
});

test('leadership service tidak dapat dipindah tanpa override permission', function () {
    $sekpri = Team::firstOrCreate(['code' => 'SEKPRI'], [
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);

    $leadershipService = Service::factory()->create([
        'code' => 'KORESPONDENSI-TEST',
        'name' => 'Layanan Korespondensi',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'is_active' => true,
    ]);
    $leadershipService->teams()->syncWithoutDetaching([
        $sekpri->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);

    // Admin without override permission revoked for testing
    $restrictedAdmin = User::factory()->create();
    $restrictedAdmin->assignRole(RoleName::ADMINISTRATOR->value);
    $restrictedAdmin->revokePermissionTo(PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value);

    $response = $this->actingAs($restrictedAdmin)->put(route('service-ownership.update', $leadershipService), [
        'team_id' => $this->teamA->id,
    ]);

    $response->assertSessionHasErrors('team_id');
});

test('update ownership mencatat audit log', function () {
    Log::shouldReceive('info')
        ->once()
        ->with('service_ownership_changed', Mockery::on(function ($context) {
            return $context['service_id'] === $this->service->id
                && $context['old_team'] === $this->teamA->id
                && $context['new_team'] === $this->teamB->id;
        }));

    $this->actingAs($this->admin)->put(route('service-ownership.update', $this->service), [
        'team_id' => $this->teamB->id,
    ])->assertSessionHasNoErrors();
});

test('appointment existing tidak berubah setelah ownership berubah', function () {
    $visitor = Visitor::factory()->create();

    $existingAppointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staffA->id,
        'visitor_id' => $visitor->id,
        'status' => 'Approved',
        'ticket_number' => 'ALK-01',
    ]);

    // Admin pindahkan ownership ke teamB
    $this->actingAs($this->admin)->put(route('service-ownership.update', $this->service), [
        'team_id' => $this->teamB->id,
    ]);

    // Janji temu lama tetap merujuk ke teamA dan staffA
    $existingAppointment->refresh();
    expect($existingAppointment->team_id)->toBe($this->teamA->id)
        ->and($existingAppointment->staff_id)->toBe($this->staffA->id)
        ->and($existingAppointment->ticket_number)->toBe('ALK-01');
});

test('ownership change preserves handlers and walk in registration creates unassigned visit', function () {
    $visitor = Visitor::factory()->create();

    // Admin ubah ownership dari teamA ke teamB
    $this->actingAs($this->admin)->put(route('service-ownership.update', $this->service), [
        'team_id' => $this->teamB->id,
    ]);

    $queueService = app(VisitQueueService::class);

    // Visit baru dibuat tanpa team awal sampai PIC ditugaskan resmi
    $visit = $queueService->create([
        'visitor_id' => $visitor->id,
        'service_id' => $this->service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    expect($this->service->fresh()->owner_team_id)->toBe($this->teamB->id)
        ->and($visit->team_id)->toBeNull();
});
