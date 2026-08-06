<?php

use App\Enums\RoleName;
use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users cannot access staff list', function () {
    $response = $this->get(route('staff.index'));

    $response->assertRedirect(route('login'));
});

test('administrator can view staff list with search and filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu = WorkUnit::factory()->create(['code' => 'DITDAYA']);
    $team = Team::factory()->create(['work_unit_id' => $wu->id, 'code' => 'TMPT']);

    $staff1 = Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'name' => 'Budi Santoso',
        'employee_number' => 'NIP-00001',
    ]);
    $staff2 = Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'name' => 'Siti Aminah',
        'employee_number' => 'NIP-00002',
    ]);

    $response = $this->actingAs($admin)->get(route('staff.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 2)
        ->where('can.create', true),
    );

    // Test search filter
    $searchResponse = $this->actingAs($admin)->get(route('staff.index', ['search' => 'Budi']));
    $searchResponse->assertOk();
    $searchResponse->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 1)
        ->where('staff.data.0.name', 'Budi Santoso'),
    );

    // Test work unit filter
    $wu2 = WorkUnit::factory()->create(['code' => 'BIROKEU']);
    $team2 = Team::factory()->create(['work_unit_id' => $wu2->id, 'code' => 'TMKU']);
    Staff::factory()->create([
        'work_unit_id' => $wu2->id,
        'team_id' => $team2->id,
        'name' => 'Other Person',
        'employee_number' => 'NIP-00003',
    ]);

    $filterResponse = $this->actingAs($admin)->get(route('staff.index', ['work_unit_id' => $wu2->id]));
    $filterResponse->assertOk();
    $filterResponse->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 1),
    );
});

test('management role has read-only access to staff list and details', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'position_id' => $position->id,
    ]);

    $listResponse = $this->actingAs($management)->get(route('staff.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->where('can.create', false),
    );

    $detailResponse = $this->actingAs($management)->get(route('staff.show', $staff));
    $detailResponse->assertOk();
    $detailResponse->assertInertia(fn (Assert $page) => $page
        ->component('staff/show')
        ->where('can.update', false)
        ->where('can.delete', false),
    );

    // Management cannot access create or edit forms
    $this->actingAs($management)->get(route('staff.create'))->assertForbidden();
    $this->actingAs($management)->get(route('staff.edit', $staff))->assertForbidden();
});

test('front office, normal staff, and registered visitors cannot access staff master data', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $regularStaff = User::factory()->create();
    $regularStaff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);
    $staff = Staff::factory()->create(['work_unit_id' => $wu->id, 'team_id' => $team->id]);

    // Front Office
    $this->actingAs($frontOffice)->get(route('staff.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('staff.show', $staff))->assertForbidden();

    // Staff (role)
    $this->actingAs($regularStaff)->get(route('staff.index'))->assertForbidden();
    $this->actingAs($regularStaff)->get(route('staff.show', $staff))->assertForbidden();

    // Visitor
    $this->actingAs($visitor)->get(route('staff.index'))->assertForbidden();
    $this->actingAs($visitor)->get(route('staff.show', $staff))->assertForbidden();
});

test('administrator can create a new staff with valid data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);
    $position = Position::factory()->create();

    $response = $this->actingAs($admin)->post(route('staff.store'), [
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'position_id' => $position->id,
        'employee_number' => 'NIP-12345',
        'name' => 'Budi Santoso',
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
        'phone' => '081234567890',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('staff.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('staff', [
        'employee_number' => 'NIP-12345',
        'name' => 'Budi Santoso',
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'position_id' => $position->id,
        'is_active' => true,
    ]);
});

test('staff email and employee_number must be unique and validated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);

    Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
        'employee_number' => 'NIP-00001',
    ]);

    // Duplicate email
    $this->actingAs($admin)->post(route('staff.store'), [
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'name' => 'Another Person',
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
    ])->assertSessionHasErrors('email');

    // Duplicate employee_number
    $this->actingAs($admin)->post(route('staff.store'), [
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'name' => 'Another Person',
        'email' => 'another@kemdiktisaintek.go.id',
        'employee_number' => 'NIP-00001',
    ])->assertSessionHasErrors('employee_number');

    // Required fields
    $this->actingAs($admin)->post(route('staff.store'), [
        'work_unit_id' => '',
        'team_id' => '',
        'name' => '',
        'email' => '',
    ])->assertSessionHasErrors(['work_unit_id', 'team_id', 'name', 'email']);
});

test('administrator can update an existing staff record', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu = WorkUnit::factory()->create();
    $wu2 = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);
    $team2 = Team::factory()->create(['work_unit_id' => $wu2->id]);
    $position = Position::factory()->create();

    $staff = Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'name' => 'Old Name',
        'email' => 'old@kemdiktisaintek.go.id',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('staff.update', $staff), [
        'work_unit_id' => $wu2->id,
        'team_id' => $team2->id,
        'position_id' => $position->id,
        'name' => 'New Name',
        'email' => 'new@kemdiktisaintek.go.id',
        'phone' => '08111111111',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('staff.index'));
    $response->assertSessionHas('success');

    $staff->refresh();
    expect($staff->name)->toBe('New Name');
    expect($staff->email)->toBe('new@kemdiktisaintek.go.id');
    expect($staff->work_unit_id)->toBe($wu2->id);
    expect($staff->team_id)->toBe($team2->id);
    expect($staff->position_id)->toBe($position->id);
    expect($staff->phone)->toBe('08111111111');
    expect($staff->is_active)->toBeFalse();
});

test('staff detail page shows relationships', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu = WorkUnit::factory()->create(['code' => 'DITDAYA', 'name' => 'Direktorat Sumber Daya']);
    $team = Team::factory()->create(['work_unit_id' => $wu->id, 'code' => 'TMPT', 'name' => 'Tim Kerja PT']);
    $position = Position::factory()->create(['code' => 'KEPALA', 'name' => 'Kepala Bagian']);

    $staff = Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'position_id' => $position->id,
        'name' => 'Budi Santoso',
    ]);

    $response = $this->actingAs($admin)->get(route('staff.show', $staff));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/show')
        ->has('staff.work_unit')
        ->where('staff.work_unit.code', 'DITDAYA')
        ->has('staff.team')
        ->where('staff.team.code', 'TMPT')
        ->has('staff.position')
        ->where('staff.position.name', 'Kepala Bagian'),
    );
});

test('administrator can soft delete a staff record', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);
    $staff = Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'name' => 'Staff to Delete',
    ]);

    $response = $this->actingAs($admin)->delete(route('staff.destroy', $staff));

    $response->assertRedirect(route('staff.index'));
    $response->assertSessionHas('success');

    $this->assertSoftDeleted('staff', [
        'id' => $staff->id,
    ]);

    expect(Staff::find($staff->id))->toBeNull();
    expect(Staff::withTrashed()->find($staff->id))->not->toBeNull();
});

test('non-admin users cannot create, update, or delete staff', function () {
    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);
    $staff = Staff::factory()->create(['work_unit_id' => $wu->id, 'team_id' => $team->id]);

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::MANAGEMENT, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('staff.store'), [
            'work_unit_id' => $wu->id,
            'team_id' => $team->id,
            'name' => 'New Staff',
            'email' => 'new@test.com',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('staff.update', $staff), [
            'work_unit_id' => $wu->id,
            'team_id' => $team->id,
            'name' => 'Updated Name',
            'email' => 'updated@test.com',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('staff.destroy', $staff))->assertForbidden();
    }
});
