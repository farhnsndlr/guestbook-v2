<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function createStaffWithRelations(): Staff
{
    $wu = WorkUnit::factory()->create();
    $team = Team::factory()->create(['work_unit_id' => $wu->id]);

    return Staff::factory()->create([
        'work_unit_id' => $wu->id,
        'team_id' => $team->id,
        'is_active' => true,
    ]);
}

function createAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    return $admin;
}

test('unauthenticated users cannot assign services', function () {
    $staff = createStaffWithRelations();
    $service = Service::factory()->create();

    $response = $this->post(route('staff.services.assign', $staff), [
        'service_id' => $service->id,
    ]);

    $response->assertRedirect(route('login'));
});

test('administrator can assign a service to a staff member', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $response = $this->actingAs($admin)->post(route('staff.services.assign', $staff), [
        'service_id' => $service->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    expect($staff->fresh()->services)->toHaveCount(1);
    expect($staff->fresh()->services->first()->id)->toBe($service->id);
});

test('administrator can remove a service from a staff member', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $staff->services()->attach($service->id);

    expect($staff->fresh()->services)->toHaveCount(1);

    $response = $this->actingAs($admin)->delete(route('staff.services.remove', [$staff, $service]));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    expect($staff->fresh()->services)->toHaveCount(0);
});

test('duplicate assignment is prevented', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $staff->services()->attach($service->id);

    $response = $this->actingAs($admin)->post(route('staff.services.assign', $staff), [
        'service_id' => $service->id,
    ]);

    $response->assertRedirect();

    expect($staff->fresh()->services)->toHaveCount(1);
});

test('cannot assign to inactive staff', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $staff->update(['is_active' => false]);
    $service = Service::factory()->create(['is_active' => true]);

    $response = $this->actingAs($admin)->post(route('staff.services.assign', $staff), [
        'service_id' => $service->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');

    expect($staff->fresh()->services)->toHaveCount(0);
});

test('cannot assign inactive service', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => false]);

    $response = $this->actingAs($admin)->post(route('staff.services.assign', $staff), [
        'service_id' => $service->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');

    expect($staff->fresh()->services)->toHaveCount(0);
});

test('non-admin users cannot assign services', function () {
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::MANAGEMENT, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        $this->actingAs($user)->post(route('staff.services.assign', $staff), [
            'service_id' => $service->id,
        ])->assertForbidden();
    }
});

test('non-admin users cannot remove services', function () {
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        $this->actingAs($user)->delete(route('staff.services.remove', [$staff, $service]))
            ->assertForbidden();
    }

    // Management: can't remove
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);
    $this->actingAs($management)->delete(route('staff.services.remove', [$staff, $service]))
        ->assertForbidden();
});

test('pivot records persist after soft delete of staff', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $staff->services()->attach($service->id);

    $this->actingAs($admin)->delete(route('staff.destroy', $staff));

    $this->assertSoftDeleted('staff', ['id' => $staff->id]);
    expect(Staff::withTrashed()->find($staff->id)->services)->toHaveCount(1);
});

test('pivot records persist after soft delete of service', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $staff->services()->attach($service->id);

    $adminService = User::factory()->create();
    $adminService->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($adminService)->delete(route('services.destroy', $service));

    $this->assertSoftDeleted('services', ['id' => $service->id]);
    expect(Service::withTrashed()->find($service->id)->staff)->toHaveCount(1);
});

test('staff detail page loads with services relationship', function () {
    $admin = createAdmin();
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true, 'code' => 'KONSULTASI', 'name' => 'Konsultasi']);

    $staff->services()->attach($service->id);

    $response = $this->actingAs($admin)->get(route('staff.show', $staff));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('staff/show')
        ->has('staff.services', 1)
        ->where('staff.services.0.code', 'KONSULTASI')
        ->has('availableServices'),
    );
});
