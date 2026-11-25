<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Services\AssignmentValidationService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->sekpriPosition = Position::firstOrCreate(
        ['name' => 'Sekretaris Pimpinan'],
        [
            'description' => 'Sekretaris Pimpinan',
            'is_active' => true,
        ],
    );

    $this->sekpriTeam = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        [
            'name' => 'Sekretariat Pimpinan',
            'is_active' => true,
        ],
    );
    if (! $this->sekpriTeam->is_active) {
        $this->sekpriTeam->update(['is_active' => true]);
    }

    $this->leadershipService = Service::where('code', 'KORESPONDENSI-PIMPINAN')
        ->orWhere('name', 'Korespondensi Pimpinan')
        ->first();

    if ($this->leadershipService === null) {
        $this->leadershipService = Service::factory()->create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'is_active' => true,
        ]);
        $this->leadershipService->forceFill(['owner_team_id' => $this->sekpriTeam->id])->save();
    } elseif ($this->leadershipService->owner_team_id !== $this->sekpriTeam->id || ! $this->leadershipService->is_active) {
        $this->leadershipService->forceFill([
            'owner_team_id' => $this->sekpriTeam->id,
            'is_active' => true,
        ])->save();
    }

    if (! $this->sekpriTeam->services()->where('services.id', $this->leadershipService->id)->exists()) {
        $this->sekpriTeam->services()->attach($this->leadershipService->id, [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ]);
    }
});

test('1 & 3 & 4: mapping a new user as Sekretaris Pimpinan creates linked Staff + SEKPRI membership and persists in Edit Tim Kerja', function () {
    $response = $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Sekpri Baru',
        'email' => 'sekpri.baru@ditdaya.kemdiktisaintek.go.id',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'role' => RoleName::LEADERSHIP_SECRETARY->value,
        'position_id' => $this->sekpriPosition->id,
    ]);

    $response->assertRedirect();

    $user = User::where('email', 'sekpri.baru@ditdaya.kemdiktisaintek.go.id')->firstOrFail();
    $staff = Staff::where('user_id', $user->id)->first();

    expect($user->hasRole(RoleName::LEADERSHIP_SECRETARY->value))->toBeTrue()
        ->and($staff)->not->toBeNull()
        ->and($staff->position_id)->toBe($this->sekpriPosition->id)
        ->and($staff->activeTeams()->pluck('teams.code')->all())->toBe(['SEKPRI']);

    // Edit Tim Kerja SEKPRI shows mapped staff selected and marked connected to user account
    $this->actingAs($this->admin)->get(route('teams.edit', $this->sekpriTeam))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('teams/edit')
            ->where('team.id', $this->sekpriTeam->id)
            ->where('team.staff_ids', [$staff->id])
            ->where('staff.0.id', $staff->id)
            ->where('staff.0.has_user', true)
        );

    // Reload / refresh persists the same state
    $this->actingAs($this->admin)->get(route('teams.edit', $this->sekpriTeam))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('team.staff_ids', [$staff->id])
        );
});

test('2 & 5 & 6: promoting existing user & linking existing staff via update/updateRole enrolls SEKPRI once without duplicates', function () {
    // Existing unlinked staff with matching email
    $existingStaff = Staff::factory()->create([
        'user_id' => null,
        'name' => 'Rina Sekpri',
        'email' => 'rina.sekpri@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);

    $user = User::factory()->create([
        'name' => 'Rina Sekpri',
        'email' => 'rina.sekpri@ditdaya.kemdiktisaintek.go.id',
    ]);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);

    // Promote via edit form (PUT /users/{id})
    $this->actingAs($this->admin)->put(route('users.update', $user), [
        'name' => 'Rina Sekpri',
        'email' => 'rina.sekpri@ditdaya.kemdiktisaintek.go.id',
        'role' => RoleName::LEADERSHIP_SECRETARY->value,
        'staff_id' => $existingStaff->id,
        'position_id' => $this->sekpriPosition->id,
    ])->assertRedirect(route('users.show', $user));

    expect(Staff::count())->toBe(1)
        ->and($existingStaff->fresh()->user_id)->toBe($user->id)
        ->and($existingStaff->fresh()->activeTeams()->pluck('teams.id')->all())->toBe([$this->sekpriTeam->id])
        ->and(TeamMembership::where('team_id', $this->sekpriTeam->id)->where('staff_id', $existingStaff->id)->count())->toBe(1);

    // Re-map same user via updateRole endpoint (idempotency check)
    $this->actingAs($this->admin)->post(route('users.role', $user), [
        'role' => RoleName::LEADERSHIP_SECRETARY->value,
    ])->assertRedirect()
        ->assertSessionMissing('requires_team_assignment');

    expect(Staff::count())->toBe(1)
        ->and(TeamMembership::where('team_id', $this->sekpriTeam->id)->where('staff_id', $existingStaff->id)->where('is_active', true)->count())->toBe(1);
});

test('2b: moving an existing Staff user from another team to Sekretaris Pimpinan switches active membership cleanly to SEKPRI', function () {
    $otherTeam = Team::factory()->create(['code' => 'KARIER', 'name' => 'Tim Karir', 'is_active' => true]);
    $staffUser = User::factory()->create(['name' => 'Pegawai Karir', 'email' => 'karir@ditdaya.kemdiktisaintek.go.id']);
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create([
        'user_id' => $staffUser->id,
        'name' => 'Pegawai Karir',
        'email' => 'karir@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    app(TeamManagementService::class)->addMember($otherTeam, $staff);

    // Admin updates role on user detail page to Sekretaris Pimpinan
    $this->actingAs($this->admin)->post(route('users.role', $staffUser), [
        'role' => RoleName::LEADERSHIP_SECRETARY->value,
    ])->assertRedirect();

    expect(Staff::count())->toBe(1)
        ->and($staff->fresh()->activeTeams()->pluck('teams.code')->all())->toBe(['SEKPRI'])
        ->and(TeamMembership::where('staff_id', $staff->id)->where('team_id', $otherTeam->id)->sole()->is_active)->toBeFalse()
        ->and(TeamMembership::where('staff_id', $staff->id)->where('team_id', $this->sekpriTeam->id)->sole()->is_active)->toBeTrue();
});

test('7 & 8: editing SEKPRI team updates memberships, validates leader, and syncs leadership cleanly', function () {
    $staffA = Staff::factory()->create(['name' => 'Anggota Satu', 'is_active' => true]);
    $staffB = Staff::factory()->create(['name' => 'Anggota Dua', 'is_active' => true]);
    $inactiveStaff = Staff::factory()->create(['name' => 'Pegawai Nonaktif', 'is_active' => false]);

    app(TeamManagementService::class)->addMember($this->sekpriTeam, $staffA);
    app(TeamManagementService::class)->addMember($this->sekpriTeam, $staffB);

    // Removing staffA and setting staffB as leader works
    $this->actingAs($this->admin)->put(route('teams.update', $this->sekpriTeam), [
        'code' => 'SEKPRI',
        'name' => 'Sekretariat Pimpinan',
        'description' => 'Sekretariat pimpinan ditdaya',
        'is_active' => true,
        'staff_ids' => [$staffB->id],
        'leader_staff_id' => $staffB->id,
        'service_ids' => [$this->leadershipService->id],
    ])->assertRedirect(route('teams.index'));

    expect($this->sekpriTeam->activeStaff()->pluck('staff.id')->all())->toBe([$staffB->id])
        ->and($this->sekpriTeam->leader()->sole()->id)->toBe($staffB->id)
        ->and($this->sekpriTeam->memberships()->where('staff_id', $staffA->id)->sole()->is_active)->toBeFalse();

    // Inactive staff cannot be selected as leader or member
    $this->actingAs($this->admin)->put(route('teams.update', $this->sekpriTeam), [
        'code' => 'SEKPRI',
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
        'staff_ids' => [$staffB->id],
        'leader_staff_id' => $inactiveStaff->id,
        'service_ids' => [$this->leadershipService->id],
    ])->assertSessionHasErrors('leader_staff_id');
});

test('9 & 10: mapped SEKPRI member is eligible for leadership service and preserves existing visits, appointments, and attendance', function () {
    $secUser = User::factory()->create([
        'name' => 'Siti Sekpri',
        'email' => 'siti.sekpri@ditdaya.kemdiktisaintek.go.id',
    ]);
    $secUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($this->admin)->post(route('users.role', $secUser), [
        'role' => RoleName::LEADERSHIP_SECRETARY->value,
    ])->assertRedirect();

    $secStaff = Staff::where('user_id', $secUser->id)->firstOrFail();

    // Existing operational records on SEKPRI / service / staff
    $attendance = TeamAttendance::factory()->create([
        'team_id' => $this->sekpriTeam->id,
        'attendance_date' => now()->toDateString(),
        'recorded_by' => $this->admin->id,
    ]);
    $visit = Visit::factory()->create([
        'service_id' => $this->leadershipService->id,
        'staff_id' => $secStaff->id,
    ]);
    $appointment = Appointment::factory()->create([
        'service_id' => $this->leadershipService->id,
        'staff_id' => $secStaff->id,
        'status' => 'Pending',
    ]);

    // Check AssignmentValidationService eligibility
    $eligibleTeam = app(AssignmentValidationService::class)->eligibleTeam($this->leadershipService, $secStaff);
    expect($eligibleTeam->id)->toBe($this->sekpriTeam->id);

    // Check command-based reconciliation is safe & idempotent on inconsistent records too
    $inconsistentUser = User::factory()->create([
        'name' => 'Sekpri Lama',
        'email' => 'sekpri.lama@ditdaya.kemdiktisaintek.go.id',
    ]);
    $inconsistentUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    expect($inconsistentUser->staff)->toBeNull();

    $this->artisan('users:reconcile-sekpri')->assertSuccessful();
    $this->artisan('users:reconcile-sekpri')->assertSuccessful();

    $inconsistentStaff = Staff::where('user_id', $inconsistentUser->id)->first();
    expect($inconsistentStaff)->not->toBeNull()
        ->and($inconsistentStaff->activeTeams()->pluck('teams.code')->all())->toBe(['SEKPRI'])
        ->and(TeamMembership::where('staff_id', $inconsistentStaff->id)->count())->toBe(1);

    // Existing data remains completely intact
    expect(TeamAttendance::find($attendance->id))->not->toBeNull()
        ->and(Visit::find($visit->id))->not->toBeNull()
        ->and(Appointment::find($appointment->id))->not->toBeNull()
        ->and($this->leadershipService->fresh()->owner_team_id)->toBe($this->sekpriTeam->id);
});
