<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Services\RbacService;
use App\Services\TeamManagementService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function createStaffWithRelations(): Staff
{
    return Staff::factory()->create([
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
    $team = presentServiceTeam($service);
    app(TeamManagementService::class)->addMember($team, $staff);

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

test('front office can assign and remove service for eligible staff', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);
    $team = presentServiceTeam($service);
    app(TeamManagementService::class)->addMember($team, $staff);

    $this->actingAs($fo)->post(route('staff.services.assign', $staff), [
        'service_id' => $service->id,
    ])->assertRedirect()->assertSessionHas('success');

    expect($staff->fresh()->services)->toHaveCount(1);

    $this->actingAs($fo)->delete(route('staff.services.remove', [$staff, $service]))
        ->assertRedirect()->assertSessionHas('success');

    expect($staff->fresh()->services)->toHaveCount(0);
});

test('unauthorized users (staff, visitor) cannot assign services', function () {
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);

    $roles = [RoleName::STAFF, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        $this->actingAs($user)->post(route('staff.services.assign', $staff), [
            'service_id' => $service->id,
        ])->assertForbidden();
    }
});

test('unauthorized users (staff, visitor) cannot remove services', function () {
    $staff = createStaffWithRelations();
    $service = Service::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $roles = [RoleName::STAFF, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        $this->actingAs($user)->delete(route('staff.services.remove', [$staff, $service]))
            ->assertForbidden();
    }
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
