<?php

use App\Enums\RoleName;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users cannot access teams list', function () {
    $response = $this->get(route('teams.index'));

    $response->assertRedirect(route('login'));
});

test('administrator can view teams list with search and filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create(['name' => 'Direktorat Sumber Daya', 'code' => 'DITDAYA']);

    $team1 = Team::factory()->create([
        'work_unit_id' => $workUnit->id,
        'name' => 'Tim Kerja Pendidikan Tinggi',
        'code' => 'TMPT',
    ]);
    $team2 = Team::factory()->create([
        'work_unit_id' => $workUnit->id,
        'name' => 'Tim Kerja Sarana Prasarana',
        'code' => 'TMSP',
    ]);

    $response = $this->actingAs($admin)->get(route('teams.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->has('teams.data', 2)
        ->where('can.create', true),
    );

    // Test search filter
    $searchResponse = $this->actingAs($admin)->get(route('teams.index', ['search' => 'Pendidikan']));
    $searchResponse->assertOk();
    $searchResponse->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->has('teams.data', 1)
        ->where('teams.data.0.code', 'TMPT'),
    );

    // Test work unit filter
    $wu2 = WorkUnit::factory()->create(['code' => 'OTHER']);
    $team3 = Team::factory()->create([
        'work_unit_id' => $wu2->id,
        'name' => 'Other Team',
        'code' => 'OTHER',
    ]);

    $filterResponse = $this->actingAs($admin)->get(route('teams.index', ['work_unit_id' => $wu2->id]));
    $filterResponse->assertOk();
    $filterResponse->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->has('teams.data', 1)
        ->where('teams.data.0.code', 'OTHER'),
    );
});

test('management role has read-only access to teams list and details', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $workUnit = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $workUnit->id]);

    $listResponse = $this->actingAs($management)->get(route('teams.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->where('can.create', false),
    );

    $detailResponse = $this->actingAs($management)->get(route('teams.show', $team));
    $detailResponse->assertOk();
    $detailResponse->assertInertia(fn (Assert $page) => $page
        ->component('teams/show')
        ->where('can.update', false)
        ->where('can.delete', false),
    );

    // Management cannot access create or edit forms
    $this->actingAs($management)->get(route('teams.create'))->assertForbidden();
    $this->actingAs($management)->get(route('teams.edit', $team))->assertForbidden();
});

test('front office, staff, and registered visitors cannot access teams', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $workUnit = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $workUnit->id]);

    // Front Office
    $this->actingAs($frontOffice)->get(route('teams.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('teams.show', $team))->assertForbidden();

    // Staff
    $this->actingAs($staff)->get(route('teams.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('teams.show', $team))->assertForbidden();

    // Visitor
    $this->actingAs($visitor)->get(route('teams.index'))->assertForbidden();
    $this->actingAs($visitor)->get(route('teams.show', $team))->assertForbidden();
});

test('administrator can create a new team with valid data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create(['code' => 'DITDAYA', 'name' => 'Direktorat Sumber Daya']);

    $response = $this->actingAs($admin)->post(route('teams.store'), [
        'work_unit_id' => $workUnit->id,
        'code' => 'TMPT',
        'name' => 'Tim Kerja Pendidikan Tinggi',
        'description' => 'Tim yang menangani layanan pendidikan tinggi',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('teams.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('teams', [
        'code' => 'TMPT',
        'name' => 'Tim Kerja Pendidikan Tinggi',
        'work_unit_id' => $workUnit->id,
        'is_active' => true,
    ]);
});

test('team code must be unique and work_unit_id is required', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create();

    Team::factory()->create([
        'work_unit_id' => $workUnit->id,
        'code' => 'TMPT',
        'name' => 'Existing Team',
    ]);

    // Duplicate code
    $dupCodeResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'work_unit_id' => $workUnit->id,
        'code' => 'TMPT',
        'name' => 'Another Team Name',
    ]);
    $dupCodeResponse->assertSessionHasErrors('code');

    // Missing work_unit_id
    $missingWuResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'code' => 'NEWCODE',
        'name' => 'New Team',
    ]);
    $missingWuResponse->assertSessionHasErrors('work_unit_id');

    // Required fields
    $emptyResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'work_unit_id' => '',
        'code' => '',
        'name' => '',
    ]);
    $emptyResponse->assertSessionHasErrors(['code', 'name', 'work_unit_id']);
});

test('team name uniqueness is scoped to work unit', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu1 = WorkUnit::factory()->create(['code' => 'WU1']);
    $wu2 = WorkUnit::factory()->create(['code' => 'WU2']);

    // Same name in same work unit → should fail
    Team::factory()->create([
        'work_unit_id' => $wu1->id,
        'code' => 'TM01',
        'name' => 'Same Team Name',
    ]);

    $dupNameResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'work_unit_id' => $wu1->id,
        'code' => 'TM02',
        'name' => 'Same Team Name',
    ]);
    $dupNameResponse->assertSessionHasErrors('name');

    // Same name in different work unit → should succeed
    $okResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'work_unit_id' => $wu2->id,
        'code' => 'TM02',
        'name' => 'Same Team Name',
    ]);
    $okResponse->assertRedirect(route('teams.index'));
    $okResponse->assertSessionHas('success');
});

test('administrator can update an existing team', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create();
    $newWorkUnit = WorkUnit::factory()->create(['code' => 'DESTWU', 'name' => 'Destination Unit']);

    $team = Team::factory()->create([
        'work_unit_id' => $workUnit->id,
        'code' => 'OLDCODE',
        'name' => 'Old Name',
        'description' => 'Old description',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('teams.update', $team), [
        'work_unit_id' => $newWorkUnit->id,
        'code' => 'NEWCODE',
        'name' => 'New Team Name',
        'description' => 'Updated description',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('teams.index'));
    $response->assertSessionHas('success');

    $team->refresh();
    expect($team->code)->toBe('NEWCODE');
    expect($team->name)->toBe('New Team Name');
    expect($team->description)->toBe('Updated description');
    expect($team->work_unit_id)->toBe($newWorkUnit->id);
    expect($team->is_active)->toBeFalse();
});

test('team detail page shows parent work unit relationship', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create([
        'code' => 'DITDAYA',
        'name' => 'Direktorat Sumber Daya',
    ]);

    $team = Team::factory()->create([
        'work_unit_id' => $workUnit->id,
        'code' => 'TMPT',
        'name' => 'Tim Kerja Pendidikan Tinggi',
    ]);

    $response = $this->actingAs($admin)->get(route('teams.show', $team));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('teams/show')
        ->has('team.work_unit')
        ->where('team.work_unit.code', 'DITDAYA')
        ->where('team.work_unit.name', 'Direktorat Sumber Daya'),
    );
});

test('administrator can soft delete a team', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create();
    $team = Team::factory()->create([
        'work_unit_id' => $workUnit->id,
        'code' => 'DELETE-ME',
        'name' => 'Team to be Deleted',
    ]);

    $response = $this->actingAs($admin)->delete(route('teams.destroy', $team));

    $response->assertRedirect(route('teams.index'));
    $response->assertSessionHas('success');

    // Verify soft delete
    $this->assertSoftDeleted('teams', [
        'id' => $team->id,
    ]);

    expect(Team::find($team->id))->toBeNull();
    expect(Team::withTrashed()->find($team->id))->not->toBeNull();
});

test('non-admin users cannot create, update, or delete teams', function () {
    $workUnit = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $workUnit->id]);

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::MANAGEMENT, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('teams.store'), [
            'work_unit_id' => $workUnit->id,
            'code' => 'NEWCODE',
            'name' => 'New Team',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('teams.update', $team), [
            'work_unit_id' => $workUnit->id,
            'code' => 'UPDATED',
            'name' => 'Updated Name',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('teams.destroy', $team))->assertForbidden();
    }
});
