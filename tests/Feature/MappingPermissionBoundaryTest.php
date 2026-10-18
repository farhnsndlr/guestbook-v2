<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOffice = User::factory()->create();
    $this->frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->staffUser = User::factory()->create();
    $this->staffUser->assignRole(RoleName::STAFF->value);
    $this->staff = Staff::factory()->create(['user_id' => $this->staffUser->id, 'is_active' => true]);

    $this->visitorUser = User::factory()->create();
    $this->visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $this->visitorUser->id]);

    $this->service = Service::factory()->create(['name' => 'Layanan Verifikasi', 'is_active' => true]);
    $this->team = Team::factory()->create(['name' => 'Tim Verifikasi', 'code' => 'VERIF', 'is_active' => true]);
    $this->team->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    app(TeamManagementService::class)->addMember($this->team, $this->staff);
});

test('administrator can access service ownership page', function (string $role): void {
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($user)->get(route('service-ownership.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('service-ownership/index'));
})->with([RoleName::ADMINISTRATOR->value]);

test('authorized roles can add and remove staff service mapping via granular endpoints', function (string $role): void {
    $actor = User::factory()->create()->assignRole($role);
    $this->actingAs($actor)->post(route('staff.services.assign', $this->staff), [
        'service_id' => $this->service->id,
    ])->assertRedirect()->assertSessionHas('success');

    expect($this->staff->fresh()->services)->toHaveCount(1);

    $this->actingAs($actor)->delete(route('staff.services.remove', [$this->staff, $this->service]))
        ->assertRedirect()->assertSessionHas('success');

    expect($this->staff->fresh()->services)->toHaveCount(0);
})->with([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

test('staff registered visitor and guests are forbidden from service ownership and granular mapping', function (): void {
    $this->actingAs($this->staffUser)->get(route('service-ownership.index'))->assertForbidden();
    $this->actingAs($this->visitorUser)->get(route('service-ownership.index'))->assertForbidden();
    auth()->logout();
    $this->get(route('service-ownership.index'))->assertRedirect(route('login'));
    $this->post(route('staff.services.assign', $this->staff), ['service_id' => $this->service->id])->assertRedirect(route('login'));
    $this->delete(route('staff.services.remove', [$this->staff, $this->service]))->assertRedirect(route('login'));

    $this->actingAs($this->staffUser)->post(route('staff.services.assign', $this->staff), [
        'service_id' => $this->service->id,
    ])->assertForbidden();

    $this->actingAs($this->visitorUser)->post(route('staff.services.assign', $this->staff), [
        'service_id' => $this->service->id,
    ])->assertForbidden();
});

test('leadership secretary cannot access mapping endpoints', function (): void {
    $secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $this->actingAs($secretary)->get(route('service-ownership.index'))->assertForbidden();
    $this->put(route('service-ownership.update', $this->service), ['team_id' => $this->team->id])->assertForbidden();
    $this->post(route('staff.services.assign', $this->staff), ['service_id' => $this->service->id])->assertForbidden();
    $this->delete(route('staff.services.remove', [$this->staff, $this->service]))->assertForbidden();
    expect($secretary->can('services.ownership.manage'))->toBeFalse()
        ->and($secretary->can('services.staff.map'))->toBeFalse();
});

test('mapping permission does not grant master data or leadership override', function (): void {
    expect($this->frontOffice->can('master-data.manage'))->toBeFalse()
        ->and($this->frontOffice->can('services.ownership.override'))->toBeFalse()
        ->and($this->admin->can('services.ownership.override'))->toBeFalse();
});

test('front office cannot mutate ownership or membership through ownership endpoint', function (): void {
    $destination = Team::factory()->create(['is_active' => true]);
    $memberships = $this->staff->teamMemberships()->get()->toArray();
    $owners = $this->service->teams()->get()->toArray();
    $this->actingAs($this->frontOffice)->get(route('service-ownership.index'))->assertForbidden();
    $this->put(route('service-ownership.update', $this->service), [
        'team_id' => $destination->id, 'staff_ids' => [$this->staff->id],
    ])->assertForbidden();
    expect($this->staff->teamMemberships()->get()->toArray())->toBe($memberships)
        ->and($this->service->teams()->get()->toArray())->toBe($owners);
});

test('mapping permission definitions and seeded permissions agree for every role', function (): void {
    foreach (app(RbacService::class)->getRolePermissionsMap() as $role => $permissions) {
        $expectedMapping = in_array(PermissionName::SERVICES_STAFF_MAP, $permissions, true);
        $expectedOwnership = in_array(PermissionName::SERVICES_OWNERSHIP_MANAGE, $permissions, true);
        $seeded = Role::findByName($role, 'web');
        expect($seeded->hasPermissionTo('services.staff.map'))->toBe($expectedMapping)
            ->and($seeded->hasPermissionTo('services.ownership.manage'))->toBe($expectedOwnership);
    }
});

test('front office cannot manage master services staff or teams', function (): void {
    $position = Position::factory()->create();

    // Master Service CRUD
    $this->actingAs($this->frontOffice)->post(route('services.store'), [
        'code' => 'ILLEGAL-SVC',
        'name' => 'Layanan Ilegal',
        'is_active' => true,
    ])->assertForbidden();

    $this->actingAs($this->frontOffice)->put(route('services.update', $this->service), [
        'code' => $this->service->code,
        'name' => 'Nama Baru',
        'is_active' => true,
    ])->assertForbidden();

    $this->actingAs($this->frontOffice)->delete(route('services.destroy', $this->service))->assertForbidden();

    // Master Team CRUD
    $this->actingAs($this->frontOffice)->post(route('teams.store'), [
        'code' => 'ILLEGAL-TM',
        'name' => 'Tim Ilegal',
        'is_active' => true,
        'staff_ids' => [],
        'service_ids' => [],
    ])->assertForbidden();

    $this->actingAs($this->frontOffice)->put(route('teams.update', $this->team), [
        'code' => $this->team->code,
        'name' => 'Nama Tim Baru',
        'is_active' => true,
        'staff_ids' => [],
        'service_ids' => [],
    ])->assertForbidden();

    $this->actingAs($this->frontOffice)->delete(route('teams.destroy', $this->team))->assertForbidden();

    // Master Staff CRUD
    $this->actingAs($this->frontOffice)->post(route('staff.store'), [
        'position_id' => $position->id,
        'name' => 'Staf Baru',
        'email' => 'newstaff@example.test',
        'is_active' => true,
    ])->assertForbidden();

    $this->actingAs($this->frontOffice)->put(route('staff.update', $this->staff), [
        'position_id' => $position->id,
        'name' => 'Ganti Nama Staf',
    ])->assertForbidden();

    $this->actingAs($this->frontOffice)->delete(route('staff.destroy', $this->staff))->assertForbidden();
});

test('front office cannot review approve reject reschedule or start appointments', function (): void {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'status' => 'Pending',
    ]);

    $this->actingAs($this->frontOffice)->post(route('appointments.approve', $appointment))->assertForbidden();
    $this->actingAs($this->frontOffice)->post(route('appointments.reject', $appointment), ['reason' => 'Reject test'])->assertForbidden();
    $this->actingAs($this->frontOffice)->post(route('appointments.reschedule', $appointment), ['scheduled_at' => now()->addDays(2)->toIso8601String()])->assertForbidden();
    $this->actingAs($this->frontOffice)->post(route('appointments.start', $appointment))->assertForbidden();
});

test('front office without override cannot transfer protected sekpri leadership service', function (): void {
    $sekpri = Team::firstOrCreate(['code' => 'SEKPRI'], [
        'name' => 'Sekretariat Pimpinan',
        'is_active' => true,
    ]);

    $leadershipService = Service::factory()->create([
        'code' => 'RBAC-LEADERSHIP',
        'name' => 'Layanan Korespondensi',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'is_active' => true,
    ]);
    $leadershipService->teams()->syncWithoutDetaching([
        $sekpri->id => ['id' => (string) Str::uuid(), 'is_active' => true],
    ]);

    $otherTeam = Team::factory()->create(['name' => 'Tim Lain', 'code' => 'LAIN', 'is_active' => true]);

    $response = $this->actingAs($this->frontOffice)->put(route('service-ownership.update', $leadershipService), [
        'team_id' => $otherTeam->id,
    ]);

    $response->assertForbidden();
    expect($leadershipService->fresh()->activeTeams()->first()->id)->toBe($sekpri->id);
});

test('administrator cannot access leadership correspondence review actions via superuser bypass', function (): void {
    $sekpriUser = User::factory()->create();
    $sekpriUser->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $correspondence = LeadershipCorrespondence::create([
        'appointment_id' => Appointment::factory()->create()->id,
        'status' => 'Submitted',
        'submitted_at' => now(),
    ]);

    // Admin should be forbidden from direct secretary review actions on leadership correspondence
    $this->actingAs($this->admin)->patch(route('appointments.leadership-correspondence.verify', [
        'appointment' => $correspondence->appointment_id,
        'leadershipCorrespondence' => $correspondence->id,
    ]))->assertForbidden();

    $this->actingAs($this->admin)->patch(route('appointments.leadership-correspondence.approve', [
        'appointment' => $correspondence->appointment_id,
        'leadershipCorrespondence' => $correspondence->id,
    ]))->assertForbidden();
});

test('inertia navigation props share manageServiceOwnership accurately per role', function (): void {
    config(['inertia.ssr.enabled' => false]);

    $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.can.manageServiceOwnership', true)
        ->where('auth.can.manageServices', true)
        ->where('auth.can.manageTeams', true)
    );

    $this->actingAs($this->frontOffice)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.can.manageServiceOwnership', false)
        ->where('auth.can.manageServices', false)
        ->where('auth.can.manageTeams', true)
    );

    $this->actingAs($this->staffUser)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.can.manageServiceOwnership', false)
        ->where('auth.can.manageServices', false)
        ->where('auth.can.manageTeams', false)
    );

    $this->actingAs($this->visitorUser)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.can.manageServiceOwnership', false)
        ->where('auth.can.manageServices', false)
        ->where('auth.can.manageTeams', false)
    );
});
