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

    $pos1 = Position::factory()->create(['name' => 'Kepala Bagian']);
    $pos2 = Position::factory()->create(['name' => 'Staff Administrasi']);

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
        ->where('positions.data.0.name', 'Kepala Bagian'),
    );
});

test('front office, staff, and registered visitors cannot access positions', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $regularStaff = User::factory()->create();
    $regularStaff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $position = Position::factory()->create();

    // Front Office
    $this->actingAs($frontOffice)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('positions.show', $position))->assertForbidden();

    // Staff
    $this->actingAs($regularStaff)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($regularStaff)->get(route('positions.show', $position))->assertForbidden();

    // Visitor
    $this->actingAs($visitor)->get(route('positions.index'))->assertForbidden();
    $this->actingAs($visitor)->get(route('positions.show', $position))->assertForbidden();
});

test('administrator can create a new position with valid data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->post(route('positions.store'), [
        'name' => 'Kepala Bagian',
        'description' => 'Pimpinan unit kerja',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('positions.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('positions', [
        'name' => 'Kepala Bagian',
        'description' => 'Pimpinan unit kerja',
        'is_active' => true,
    ]);
});

test('position name must be unique and is validated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    Position::factory()->create([
        'name' => 'Kepala Bagian',
    ]);

    // Duplicate name
    $dupNameResponse = $this->actingAs($admin)->post(route('positions.store'), [
        'name' => 'Kepala Bagian',
    ]);
    $dupNameResponse->assertSessionHasErrors('name');

    // Required fields
    $emptyResponse = $this->actingAs($admin)->post(route('positions.store'), [
        'name' => '',
    ]);
    $emptyResponse->assertSessionHasErrors(['name']);
});

test('administrator can update an existing position', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create([
        'name' => 'Old Name',
        'description' => 'Old description',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('positions.update', $position), [
        'name' => 'New Position Name',
        'description' => 'Updated description',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('positions.index'));
    $response->assertSessionHas('success');

    $position->refresh();
    expect($position->name)->toBe('New Position Name');
    expect($position->description)->toBe('Updated description');
    expect($position->is_active)->toBeFalse();
});

test('administrator can soft delete a position', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create([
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

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('positions.store'), [
            'name' => 'New Position',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('positions.update', $position), [
            'name' => 'Updated Name',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('positions.destroy', $position))->assertForbidden();
    }
});
