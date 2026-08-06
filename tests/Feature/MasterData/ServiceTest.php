<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\User;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users cannot access services list', function () {
    $response = $this->get(route('services.index'));

    $response->assertRedirect(route('login'));
});

test('administrator can view services list with search and filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $svc1 = Service::factory()->create(['name' => 'Konsultasi', 'code' => 'KONSULTASI']);
    $svc2 = Service::factory()->create(['name' => 'Koordinasi', 'code' => 'KOORDINASI']);

    $response = $this->actingAs($admin)->get(route('services.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('services/index')
        ->has('services.data', 2)
        ->where('can.create', true),
    );

    // Test search filter
    $searchResponse = $this->actingAs($admin)->get(route('services.index', ['search' => 'Konsultasi']));
    $searchResponse->assertOk();
    $searchResponse->assertInertia(fn (Assert $page) => $page
        ->component('services/index')
        ->has('services.data', 1)
        ->where('services.data.0.code', 'KONSULTASI'),
    );
});

test('management role has read-only access to services list and details', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $service = Service::factory()->create(['name' => 'Konsultasi', 'code' => 'KONSULTASI']);

    $listResponse = $this->actingAs($management)->get(route('services.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('services/index')
        ->where('can.create', false),
    );

    $detailResponse = $this->actingAs($management)->get(route('services.show', $service));
    $detailResponse->assertOk();
    $detailResponse->assertInertia(fn (Assert $page) => $page
        ->component('services/show')
        ->where('can.update', false)
        ->where('can.delete', false),
    );

    // Management cannot access create or edit forms
    $this->actingAs($management)->get(route('services.create'))->assertForbidden();
    $this->actingAs($management)->get(route('services.edit', $service))->assertForbidden();
});

test('front office, staff, and registered visitors cannot access services', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $service = Service::factory()->create();

    // Front Office
    $this->actingAs($frontOffice)->get(route('services.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('services.show', $service))->assertForbidden();

    // Staff
    $this->actingAs($staff)->get(route('services.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('services.show', $service))->assertForbidden();

    // Visitor
    $this->actingAs($visitor)->get(route('services.index'))->assertForbidden();
    $this->actingAs($visitor)->get(route('services.show', $service))->assertForbidden();
});

test('administrator can create a new service with valid data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->post(route('services.store'), [
        'code' => 'KONSULTASI',
        'name' => 'Konsultasi',
        'description' => 'Layanan konsultasi teknis',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('services.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('services', [
        'code' => 'KONSULTASI',
        'name' => 'Konsultasi',
        'is_active' => true,
    ]);
});

test('service code and name must be unique and are validated', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    Service::factory()->create([
        'code' => 'KONSULTASI',
        'name' => 'Konsultasi',
    ]);

    // Duplicate code
    $dupCodeResponse = $this->actingAs($admin)->post(route('services.store'), [
        'code' => 'KONSULTASI',
        'name' => 'Another Service Name',
    ]);
    $dupCodeResponse->assertSessionHasErrors('code');

    // Duplicate name
    $dupNameResponse = $this->actingAs($admin)->post(route('services.store'), [
        'code' => 'NEWCODE',
        'name' => 'Konsultasi',
    ]);
    $dupNameResponse->assertSessionHasErrors('name');

    // Required fields
    $emptyResponse = $this->actingAs($admin)->post(route('services.store'), [
        'code' => '',
        'name' => '',
    ]);
    $emptyResponse->assertSessionHasErrors(['code', 'name']);
});

test('administrator can update an existing service', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $service = Service::factory()->create([
        'code' => 'OLDCODE',
        'name' => 'Old Name',
        'description' => 'Old description',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('services.update', $service), [
        'code' => 'NEWCODE',
        'name' => 'New Service Name',
        'description' => 'Updated description',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('services.index'));
    $response->assertSessionHas('success');

    $service->refresh();
    expect($service->code)->toBe('NEWCODE');
    expect($service->name)->toBe('New Service Name');
    expect($service->description)->toBe('Updated description');
    expect($service->is_active)->toBeFalse();
});

test('administrator can soft delete a service', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $service = Service::factory()->create([
        'code' => 'DELETE-ME',
        'name' => 'Service to be Deleted',
    ]);

    $response = $this->actingAs($admin)->delete(route('services.destroy', $service));

    $response->assertRedirect(route('services.index'));
    $response->assertSessionHas('success');

    // Verify soft delete
    $this->assertSoftDeleted('services', [
        'id' => $service->id,
    ]);

    expect(Service::find($service->id))->toBeNull();
    expect(Service::withTrashed()->find($service->id))->not->toBeNull();
});

test('non-admin users cannot create, update, or delete services', function () {
    $service = Service::factory()->create();

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::MANAGEMENT, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('services.store'), [
            'code' => 'NEWCODE',
            'name' => 'New Service',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('services.update', $service), [
            'code' => 'UPDATED',
            'name' => 'Updated Name',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('services.destroy', $service))->assertForbidden();
    }
});
