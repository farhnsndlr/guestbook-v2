<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\AssignmentHistory;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use App\Services\StaffService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->teamA = Team::factory()->create(['name' => 'Tim Alfa', 'code' => 'ALFA']);
    $this->teamB = Team::factory()->create(['name' => 'Tim Beta', 'code' => 'BETA']);
    $this->staff = Staff::factory()->create(['name' => 'Budi Santoso', 'is_active' => true]);
});

test('staff cannot have multiple active memberships when moving teams via service', function (): void {
    $service = app(TeamManagementService::class);

    $membershipA = $service->addMember($this->teamA, $this->staff);
    expect($this->staff->activeTeams()->count())->toBe(1)
        ->and($this->staff->activeTeams()->first()->id)->toBe($this->teamA->id);

    $membershipB = $service->addMember($this->teamB, $this->staff);
    $this->staff->refresh();

    expect($this->staff->activeTeams()->count())->toBe(1)
        ->and($this->staff->activeTeams()->first()->id)->toBe($this->teamB->id)
        ->and($this->staff->teamMemberships()->count())->toBe(2);

    $oldMembership = TeamMembership::findOrFail($membershipA->id);
    expect($oldMembership->is_active)->toBeFalse()
        ->and($oldMembership->left_at)->not->toBeNull();

    $newMembership = TeamMembership::findOrFail($membershipB->id);
    expect($newMembership->is_active)->toBeTrue()
        ->and($newMembership->left_at)->toBeNull();
});

test('moving staff deactivates leadership in old team', function (): void {
    $service = app(TeamManagementService::class);

    $service->addMember($this->teamA, $this->staff);
    $service->setLeader($this->teamA, $this->staff);

    expect($this->teamA->leader()->first()->id)->toBe($this->staff->id);

    $service->addMember($this->teamB, $this->staff);

    expect($this->teamA->leader()->count())->toBe(0)
        ->and($this->teamA->memberships()->where('staff_id', $this->staff->id)->sole()->is_leader)->toBeFalse();
});

test('setting leader automatically creates active team membership', function (): void {
    $service = app(TeamManagementService::class);

    expect($this->staff->teamMemberships()->count())->toBe(0);

    $service->setLeader($this->teamA, $this->staff);

    expect($this->staff->activeTeams()->count())->toBe(1)
        ->and($this->staff->activeTeams()->first()->id)->toBe($this->teamA->id)
        ->and($this->teamA->leader()->first()->id)->toBe($this->staff->id);
});

test('creating team with leader automatically includes leader in active membership', function (): void {
    $response = $this->actingAs($this->admin)->post(route('teams.store'), [
        'code' => 'GAMMA',
        'name' => 'Tim Gamma',
        'description' => 'Deskripsi tim gamma',
        'is_active' => true,
        'staff_ids' => [], // Empty staff list submitted by admin
        'leader_staff_id' => $this->staff->id,
        'service_ids' => [],
    ]);

    $response->assertRedirect(route('teams.index'));

    $newTeam = Team::where('code', 'GAMMA')->firstOrFail();
    expect($newTeam->leader()->first()->id)->toBe($this->staff->id)
        ->and($newTeam->activeStaff()->pluck('staff.id')->all())->toContain($this->staff->id)
        ->and($this->staff->activeTeams()->count())->toBe(1);
});

test('updating team with leader automatically includes leader in active membership', function (): void {
    $response = $this->actingAs($this->admin)->put(route('teams.update', $this->teamA), [
        'code' => $this->teamA->code,
        'name' => $this->teamA->name,
        'description' => 'Deskripsi tim alfa baru',
        'is_active' => true,
        'staff_ids' => [], // Leader not in staff_ids
        'leader_staff_id' => $this->staff->id,
        'service_ids' => [],
    ]);

    $response->assertRedirect(route('teams.index'));

    expect($this->teamA->leader()->first()->id)->toBe($this->staff->id)
        ->and($this->teamA->activeStaff()->pluck('staff.id')->all())->toContain($this->staff->id)
        ->and($this->staff->activeTeams()->count())->toBe(1);
});

test('controller assign teams rejects more than one team', function (): void {
    $response = $this->actingAs($this->admin)->post(route('staff.teams.assign', $this->staff), [
        'team_ids' => [$this->teamA->id, $this->teamB->id],
    ]);

    $response->assertSessionHasErrors('team_ids');
    expect($this->staff->activeTeams()->count())->toBe(0);
});

test('controller assign teams moves staff cleanly to new team', function (): void {
    $responseA = $this->actingAs($this->admin)->post(route('staff.teams.assign', $this->staff), [
        'team_ids' => [$this->teamA->id],
    ]);
    $responseA->assertSessionHasNoErrors();
    expect($this->staff->activeTeams()->sole()->id)->toBe($this->teamA->id);

    $responseB = $this->actingAs($this->admin)->post(route('staff.teams.assign', $this->staff), [
        'team_ids' => [$this->teamB->id],
    ]);
    $responseB->assertSessionHasNoErrors();

    $this->staff->refresh();
    expect($this->staff->activeTeams()->count())->toBe(1)
        ->and($this->staff->activeTeams()->sole()->id)->toBe($this->teamB->id)
        ->and($this->staff->teamMemberships()->count())->toBe(2);
});

test('staff service update enforces single active team', function (): void {
    $staffService = app(StaffService::class);

    $staffService->update($this->staff, [
        'team_ids' => [$this->teamA->id],
    ]);
    expect($this->staff->activeTeams()->sole()->id)->toBe($this->teamA->id);

    $staffService->update($this->staff, [
        'team_ids' => [$this->teamB->id],
    ]);

    $this->staff->refresh();
    expect($this->staff->activeTeams()->count())->toBe(1)
        ->and($this->staff->activeTeams()->sole()->id)->toBe($this->teamB->id);
});

test('sync staff teams rejects multiple teams with validation exception', function (): void {
    $service = app(TeamManagementService::class);

    expect(fn () => $service->syncStaffTeams($this->staff, [$this->teamA->id, $this->teamB->id]))
        ->toThrow(ValidationException::class);
});

test('membership change does not alter historical ticket team_id or assignment histories', function (): void {
    $service = Service::factory()->create();
    $this->teamA->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $this->teamB->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    app(TeamManagementService::class)->addMember($this->teamA, $this->staff);

    // Create visit and appointment assigned to staff on teamA
    $visit = Visit::factory()->create([
        'service_id' => $service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staff->id,
        'assigned_by' => $this->admin->id,
        'assigned_at' => now(),
    ]);

    $visit->assignmentHistories()->create([
        'previous_team_id' => null,
        'new_team_id' => $this->teamA->id,
        'previous_staff_id' => null,
        'new_staff_id' => $this->staff->id,
        'action' => 'assigned',
        'reason' => 'Penugasan awal',
        'assigned_by' => $this->admin->id,
    ]);

    $appointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'team_id' => $this->teamA->id,
        'staff_id' => $this->staff->id,
        'assigned_by' => $this->admin->id,
        'assigned_at' => now(),
    ]);

    $appointment->assignmentHistories()->create([
        'previous_team_id' => null,
        'new_team_id' => $this->teamA->id,
        'previous_staff_id' => null,
        'new_staff_id' => $this->staff->id,
        'action' => 'assigned',
        'reason' => 'Penugasan awal appointment',
        'assigned_by' => $this->admin->id,
    ]);

    // Move staff from Team A to Team B
    app(TeamManagementService::class)->addMember($this->teamB, $this->staff);

    $visit->refresh();
    $appointment->refresh();

    // Verify historical team_id and staff_id are completely untouched
    expect($visit->team_id)->toBe($this->teamA->id)
        ->and($visit->staff_id)->toBe($this->staff->id)
        ->and($appointment->team_id)->toBe($this->teamA->id)
        ->and($appointment->staff_id)->toBe($this->staff->id);

    // Verify assignment histories are completely untouched
    expect(AssignmentHistory::count())->toBe(2);
    $historyVisit = $visit->assignmentHistories()->sole();
    expect($historyVisit->new_team_id)->toBe($this->teamA->id)
        ->and($historyVisit->new_staff_id)->toBe($this->staff->id);

    $historyAppt = $appointment->assignmentHistories()->sole();
    expect($historyAppt->new_team_id)->toBe($this->teamA->id)
        ->and($historyAppt->new_staff_id)->toBe($this->staff->id);
});

test('ambiguous existing memberships require explicit reconciliation', function (): void {
    foreach ([$this->teamA, $this->teamB] as $team) {
        TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $this->staff->id, 'is_active' => true]);
    }

    expect(fn () => app(TeamManagementService::class)->addMember($this->teamA, $this->staff))
        ->toThrow(ValidationException::class);
    expect($this->staff->teamMemberships()->where('is_active', true)->count())->toBe(2);
});

test('failed team update rolls back an already moved member', function (): void {
    $management = app(TeamManagementService::class);
    $management->addMember($this->teamA, $this->staff);
    $inactiveService = Service::factory()->create(['is_active' => false]);

    expect(fn () => $management->update($this->teamB, [
        'code' => $this->teamB->code,
        'name' => $this->teamB->name,
        'is_active' => true,
        'staff_ids' => [$this->staff->id],
        'leader_staff_id' => null,
        'service_ids' => [$inactiveService->id],
    ]))->toThrow(ValidationException::class);

    expect($this->staff->activeTeams()->sole()->id)->toBe($this->teamA->id)
        ->and($this->staff->teamMemberships()->count())->toBe(1)
        ->and($this->staff->teamMemberships()->sole()->left_at)->toBeNull();
});

test('moving staff fails atomically if database exception occurs', function (): void {
    app(TeamManagementService::class)->addMember($this->teamA, $this->staff);
    expect($this->staff->activeTeams()->sole()->id)->toBe($this->teamA->id);

    // Attempt moving to non-existent team
    $fakeTeam = new Team;
    $fakeTeam->id = (string) Str::uuid();
    $fakeTeam->is_active = true;

    try {
        app(TeamManagementService::class)->addMember($fakeTeam, $this->staff);
    } catch (Throwable $e) {
        // Expected
    }

    $this->staff->refresh();
    expect($this->staff->activeTeams()->count())->toBe(1)
        ->and($this->staff->activeTeams()->sole()->id)->toBe($this->teamA->id);
});
