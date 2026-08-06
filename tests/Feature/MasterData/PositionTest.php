<?php

use App\Enums\RoleName;
use App\Models\Position;
use App\Models\User;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users cannot access positions list', function () {
    $response = $this->get(route('positions.index'));

    $response->assertRedirect(route('login'));
});

test('administrator can view positions list with search and filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $pos1 = Position::factory()->create(['name' => 'Kepala Bagian', 'code' => 'KEPALA']);
    $pos2 = Position::factory()->create(['name' => 'Staff Administrasi', 'code' => 'STAFF-ADM']);

    $response = $this->actingAs($admin)->get(route('positions.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('positions/index')
        ->has('positions.data', 2)
        ->where('can.create', true),
    );

    // Test search filter
    $searchResponse = $this->actingAs($admin)->get(route('positions.index', ['search' => 'Kepala']));
    $searchResponse->assertOk();
    $searchResponse->assertInertia(fn (Assert $page) => $page
        ->component('positions/index')
        ->has('positions.data', 1)
        ->where('positions.data.0.code', 'KEPALA'),
    );
});

test('management role has read-only access to positions list and details', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $position = Position::factory()->create(['name' => 'Kepala Bagian', 'code' => 'KEPALA']);

    $listResponse = $this->actingAs($management)->get(route('positions.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('positions/index')
        ->where('can.create', false),
    );

    $detailResponse = $this->actingAs($management)->get(route('positions.show', $position));
    $detailResponse->assertOk();
    $detailResponse->assertInertia(fn (Assert $page) => $page
        ->component('positions/show')
        ->where('can.update', false)
        ->where('can.delete', false),
    );

    // Management cannot access create or edit forms
    $this->actingAs($management)->get(route('positions.create'))->assertForbidden();
    $this->actingAs($management)->get(route('positions.edit', $position))->assertForbidden();
});

test('front office, staff, and registered visitors cannot access positions', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $position = Position::factory()->create();

    // Front Office
    $this->actingAs($frontOffice)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('positions.show', $position))->assertForbidden();

    // Staff
    $this->actingAs($staff)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('positions.show', $position))->assertForbidden();

    // Visitor
    $this->actingAs($visitor)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($visitor)->get(route('positions.show', $position))->assertForbidden();
});

test('administrator can create a new position with valid data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->post(route('positions.store'), [
        'code' => 'KEPALA',
        'name' => 'Kepala Bagian',
        'description' => 'Pimpinan unit kerja',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('positions.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('positions', [
        'code' => 'KEPALA',
        'name' => 'Kepala Bagian',
        'is_active' => true,
    ]);
});

test('position code and name must be unique and are validated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    Position::factory()->create([
        'code' => 'KEPALA',
        'name' => 'Kepala Bagian',
    ]);

    // Duplicate code
    $dupCodeResponse = $this->actingAs($admin)->post(route('positions.store'), [
        'code' => 'KEPALA',
        'name' => 'Another Position Name',
    ]);
    $dupCodeResponse->assertSessionHasErrors('code');

    // Duplicate name
    $dupNameResponse = $this->actingAs($admin)->post(route('positions.store'), [
        'code' => 'NEWCODE',
        'name' => 'Kepala Bagian',
    ]);
    $dupNameResponse->assertSessionHasErrors('name');

    // Required fields
    $emptyResponse = $this->actingAs($admin)->post(route('positions.store'), [
        'code' => '',
        'name' => '',
    ]);
    $emptyResponse->assertSessionHasErrors(['code', 'name']);
});

test('administrator can update an existing position', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create([
        'code' => 'OLDCODE',
        'name' => 'Old Name',
        'description' => 'Old description',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('positions.update', $position), [
        'code' => 'NEWCODE',
        'name' => 'New Position Name',
        'description' => 'Updated description',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('positions.index'));
    $response->assertSessionHas('success');

    $position->refresh();
    expect($position->code)->toBe('NEWCODE');
    expect($position->name)->toBe('New Position Name');
    expect($position->description)->toBe('Updated description');
    expect($position->is_active)->toBeFalse();
});

test('administrator can soft delete a position', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create([
        'code' => 'DELETE-ME',
        'name' => 'Position to be Deleted',
    ]);

    $response = $this->actingAs($admin)->delete(route('positions.destroy', $position));

    $response->assertRedirect(route('positions.index'));
    $response->assertSessionHas('success');

    // Verify soft delete
    $this->assertSoftDeleted('positions', [
        'id' => $position->id,
    ]);

    expect(Position::find($position->id))->toBeNull();
    expect(Position::withTrashed()->find($position->id))->not->toBeNull();
});

test('non-admin users cannot create, update, or delete positions', function () {
    $position = Position::factory()->create();

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::MANAGEMENT, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('positions.store'), [
            'code' => 'NEWCODE',
            'name' => 'New Position',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('positions.update', $position), [
            'code' => 'UPDATED',
            'name' => 'Updated Name',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('positions.destroy', $position))->assertForbidden();
    }
});
