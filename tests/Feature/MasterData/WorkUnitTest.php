<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users cannot access work units list', function () {
    $response = $this->get(route('work-units.index'));

    $response->assertRedirect(route('login'));
});

test('administrator can view work units list with search and filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $unit1 = WorkUnit::factory()->create(['name' => 'Direktorat Sumber Daya', 'code' => 'DITDAYA']);
    $unit2 = WorkUnit::factory()->create(['name' => 'Biro Keuangan', 'code' => 'BIROKEU']);

    $response = $this->actingAs($admin)->get(route('work-units.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('work-units/index')
        ->has('workUnits.data', 2)
        ->where('can.create', true),
    );

    // Test search filter
    $searchResponse = $this->actingAs($admin)->get(route('work-units.index', ['search' => 'Sumber Daya']));
    $searchResponse->assertOk();
    $searchResponse->assertInertia(fn (Assert $page) => $page
        ->component('work-units/index')
        ->has('workUnits.data', 1)
        ->where('workUnits.data.0.code', 'DITDAYA'),
    );
});

test('management role has read-only access to work units list and details', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $workUnit = WorkUnit::factory()->create(['name' => 'Direktorat Sumber Daya', 'code' => 'DITDAYA']);

    $listResponse = $this->actingAs($management)->get(route('work-units.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('work-units/index')
        ->where('can.create', false),
    );

    $detailResponse = $this->actingAs($management)->get(route('work-units.show', $workUnit));
    $detailResponse->assertOk();
    $detailResponse->assertInertia(fn (Assert $page) => $page
        ->component('work-units/show')
        ->where('can.update', false)
        ->where('can.delete', false),
    );

    // Management cannot access create or edit forms
    $this->actingAs($management)->get(route('work-units.create'))->assertForbidden();
    $this->actingAs($management)->get(route('work-units.edit', $workUnit))->assertForbidden();
});

test('front office, staff, and registered visitors cannot access work units', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $workUnit = WorkUnit::factory()->create();

    // Front Office
    $this->actingAs($frontOffice)->get(route('work-units.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('work-units.show', $workUnit))->assertForbidden();

    // Staff
    $this->actingAs($staff)->get(route('work-units.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('work-units.show', $workUnit))->assertForbidden();

    // Visitor
    $this->actingAs($visitor)->get(route('work-units.index'))->assertForbidden();
    $this->actingAs($visitor)->get(route('work-units.show', $workUnit))->assertForbidden();
});

test('administrator can create a new work unit with valid data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->post(route('work-units.store'), [
        'code' => 'DITDAYA',
        'name' => 'Direktorat Sumber Daya',
        'description' => 'Unit kerja pengelola sumber daya pendidikan tinggi',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('work-units.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('work_units', [
        'code' => 'DITDAYA',
        'name' => 'Direktorat Sumber Daya',
        'is_active' => true,
    ]);
});

test('work unit code and name must be unique and are validated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    WorkUnit::factory()->create([
        'code' => 'DITDAYA',
        'name' => 'Direktorat Sumber Daya',
    ]);

    // Duplicate code
    $dupCodeResponse = $this->actingAs($admin)->post(route('work-units.store'), [
        'code' => 'DITDAYA',
        'name' => 'Another Unit Name',
    ]);
    $dupCodeResponse->assertSessionHasErrors('code');

    // Duplicate name
    $dupNameResponse = $this->actingAs($admin)->post(route('work-units.store'), [
        'code' => 'NEWCODE',
        'name' => 'Direktorat Sumber Daya',
    ]);
    $dupNameResponse->assertSessionHasErrors('name');

    // Required fields
    $emptyResponse = $this->actingAs($admin)->post(route('work-units.store'), [
        'code' => '',
        'name' => '',
    ]);
    $emptyResponse->assertSessionHasErrors(['code', 'name']);
});

test('administrator can update an existing work unit', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create([
        'code' => 'OLDCODE',
        'name' => 'Old Name',
        'description' => 'Old description',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('work-units.update', $workUnit), [
        'code' => 'NEWCODE',
        'name' => 'New Unit Name',
        'description' => 'Updated description',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('work-units.index'));
    $response->assertSessionHas('success');

    $workUnit->refresh();
    expect($workUnit->code)->toBe('NEWCODE');
    expect($workUnit->name)->toBe('New Unit Name');
    expect($workUnit->description)->toBe('Updated description');
    expect($workUnit->is_active)->toBeFalse();
});

test('administrator can soft delete a work unit', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $workUnit = WorkUnit::factory()->create([
        'code' => 'DELETE-ME',
        'name' => 'Unit to be Deleted',
    ]);

    $response = $this->actingAs($admin)->delete(route('work-units.destroy', $workUnit));

    $response->assertRedirect(route('work-units.index'));
    $response->assertSessionHas('success');

    // Verify soft delete
    $this->assertSoftDeleted('work_units', [
        'id' => $workUnit->id,
    ]);

    expect(WorkUnit::find($workUnit->id))->toBeNull();
    expect(WorkUnit::withTrashed()->find($workUnit->id))->not->toBeNull();
});
