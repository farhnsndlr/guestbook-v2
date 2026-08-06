<?php

use App\Enums\RoleName;
use App\Models\Team;
use App\Models\User;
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

    $team1 = Team::factory()->create(['name' => 'Tim Kerja Pendidikan Tinggi', 'code' => 'TMPT']);
    $team2 = Team::factory()->create(['name' => 'Tim Kerja Sarana Prasarana', 'code' => 'TMSP']);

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
});

test('management role has read-only access to teams list and details', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $team = Team::factory()->create();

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

    $team = Team::factory()->create();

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

    $response = $this->actingAs($admin)->post(route('teams.store'), [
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
        'is_active' => true,
    ]);
});

test('team code and name must be unique and are validated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    Team::factory()->create([
        'code' => 'TMPT',
        'name' => 'Tim Kerja Pendidikan Tinggi',
    ]);

    // Duplicate code
    $dupCodeResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'code' => 'TMPT',
        'name' => 'Another Team Name',
    ]);
    $dupCodeResponse->assertSessionHasErrors('code');

    // Duplicate name
    $dupNameResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'code' => 'NEWCODE',
        'name' => 'Tim Kerja Pendidikan Tinggi',
    ]);
    $dupNameResponse->assertSessionHasErrors('name');

    // Required fields
    $emptyResponse = $this->actingAs($admin)->post(route('teams.store'), [
        'code' => '',
        'name' => '',
    ]);
    $emptyResponse->assertSessionHasErrors(['code', 'name']);
});

test('administrator can update an existing team', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $team = Team::factory()->create([
        'code' => 'OLDCODE',
        'name' => 'Old Name',
        'description' => 'Old description',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('teams.update', $team), [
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
    expect($team->is_active)->toBeFalse();
});

test('administrator can soft delete a team', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $team = Team::factory()->create([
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
    $team = Team::factory()->create();

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::MANAGEMENT, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('teams.store'), [
            'code' => 'NEWCODE',
            'name' => 'New Team',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('teams.update', $team), [
            'code' => 'UPDATED',
            'name' => 'Updated Name',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('teams.destroy', $team))->assertForbidden();
    }
});
