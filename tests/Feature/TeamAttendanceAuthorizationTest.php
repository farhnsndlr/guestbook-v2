<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('front office with proper permission can open team attendances index', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::FRONT_OFFICE->value);

    expect($user->hasPermissionTo(PermissionName::TeamAttendancesView->value))->toBeTrue();

    $response = $this->actingAs($user)->get(route('team-attendances.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('team-attendances/index')
        ->where('layout_variant', 'front_office')
    );
});

test('front office without team attendances view permission receives 403 forbidden', function () {
    $user = User::factory()->create();
    $role = Role::findByName(RoleName::FRONT_OFFICE->value);
    $role->revokePermissionTo(PermissionName::TeamAttendancesView->value);
    $user->assignRole(RoleName::FRONT_OFFICE->value);

    expect($user->hasPermissionTo(PermissionName::TeamAttendancesView->value))->toBeFalse();

    $response = $this->actingAs($user)->get(route('team-attendances.index'));

    $response->assertForbidden();
});

test('attendance management actions follow team attendances manage permission', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::FRONT_OFFICE->value);
    $team = Team::factory()->create(['is_active' => true]);
    $today = now('Asia/Jakarta')->toDateString();

    $this->actingAs($user)->post(route('team-attendances.store'), [
        'team_id' => $team->id,
        'attendance_date' => $today,
        'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $attendance = TeamAttendance::where('team_id', $team->id)->where('attendance_date', $today)->first();
    expect($attendance)->not->toBeNull();

    // Revoking manage permission from role denies store and update
    $role = Role::findByName(RoleName::FRONT_OFFICE->value);
    $role->revokePermissionTo(PermissionName::TeamAttendancesManage->value);
    expect($user->hasPermissionTo(PermissionName::TeamAttendancesManage->value))->toBeFalse();

    $this->actingAs($user)->post(route('team-attendances.store'), [
        'team_id' => $team->id,
        'attendance_date' => $today,
        'status' => 'absent',
    ])->assertForbidden();

    $this->actingAs($user)->patch(route('team-attendances.update', $attendance), [
        'status' => 'absent',
    ])->assertForbidden();
});

test('front office cannot create, update, delete teams, manage members or map services', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::FRONT_OFFICE->value);
    $team = Team::factory()->create(['code' => 'T-TEST', 'name' => 'Tim Pengujian']);
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    // Cannot create team
    $this->actingAs($user)->post(route('teams.store'), [
        'code' => 'T-NEW',
        'name' => 'Tim Baru',
        'is_active' => true,
        'staff_ids' => [$staff->id],
        'service_ids' => [$service->id],
    ])->assertForbidden();

    // Cannot update team
    $this->actingAs($user)->put(route('teams.update', $team), [
        'code' => 'T-RENAMED',
        'name' => 'Tim Diubah',
        'is_active' => true,
        'staff_ids' => [],
        'service_ids' => [],
    ])->assertForbidden();

    // Cannot delete team
    $this->actingAs($user)->delete(route('teams.destroy', $team))->assertForbidden();

    // UI flags on teams index are read-only
    $response = $this->actingAs($user)->get(route('teams.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->where('can.create', false)
        ->where('can.update', false)
    );
});

test('administrator, staff, and secretary access to attendances have no regressions', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);

    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    // Administrator has full access
    $this->actingAs($admin)->get(route('team-attendances.index'))->assertOk();

    // Staff cannot access team attendances
    $this->actingAs($staffUser)->get(route('team-attendances.index'))->assertForbidden();

    // Secretary has view capability
    $this->actingAs($secretary)->get(route('team-attendances.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('layout_variant', 'secretary')
        );

    // Secretary does not have dashboard.view and is denied general dashboard
    expect($secretary->hasPermissionTo(PermissionName::DASHBOARD_VIEW->value))->toBeFalse();
    $this->actingAs($secretary)->get(route('dashboard'))->assertForbidden();
});
