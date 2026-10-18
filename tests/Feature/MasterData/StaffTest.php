<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use App\Services\StaffService as StaffManagementService;
use App\Services\TeamManagementService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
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

    $position = Position::factory()->create(['name' => 'Direktur']);

    $staff1 = Staff::factory()->create([
        'position_id' => $position->id,
        'name' => 'Budi Santoso',
    ]);
    $staff2 = Staff::factory()->create([
        'position_id' => $position->id,
        'name' => 'Siti Aminah',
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

    // Test position filter
    $position2 = Position::factory()->create(['name' => 'Kasubdit']);
    Staff::factory()->create([
        'position_id' => $position2->id,
        'name' => 'Other Person',
    ]);

    $filterResponse = $this->actingAs($admin)->get(route('staff.index', ['position_id' => $position2->id]));
    $filterResponse->assertOk();
    $filterResponse->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 1),
    );
});

test('front office, normal staff, and registered visitors cannot access staff master data', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $regularStaff = User::factory()->create();
    $regularStaff->assignRole(RoleName::STAFF->value);

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $position = Position::factory()->create();
    $staff = Staff::factory()->create(['position_id' => $position->id]);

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

    $position = Position::factory()->create();

    $response = $this->actingAs($admin)->post(route('staff.store'), [
        'position_id' => $position->id,
        'name' => 'Budi Santoso',
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
        'phone' => '081234567890',
        'is_active' => true,
    ]);

    $response->assertRedirect(route('staff.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('staff', [
        'name' => 'Budi Santoso',
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
        'position_id' => $position->id,
        'is_active' => true,
    ]);
});

test('staff email must be unique and position_id is required', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create();

    Staff::factory()->create([
        'position_id' => $position->id,
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
    ]);

    // Duplicate email
    $this->actingAs($admin)->post(route('staff.store'), [
        'position_id' => $position->id,
        'name' => 'Another Person',
        'email' => 'budi.santoso@kemdiktisaintek.go.id',
    ])->assertSessionHasErrors('email');

    // Required fields
    $this->actingAs($admin)->post(route('staff.store'), [
        'position_id' => '',
        'name' => '',
        'email' => '',
    ])->assertSessionHasErrors(['position_id', 'name', 'email']);
});

test('administrator can update an existing staff record', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position1 = Position::factory()->create();
    $position2 = Position::factory()->create();

    $staff = Staff::factory()->create([
        'position_id' => $position1->id,
        'name' => 'Old Name',
        'email' => 'old@kemdiktisaintek.go.id',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->put(route('staff.update', $staff), [
        'position_id' => $position2->id,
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
    expect($staff->position_id)->toBe($position2->id);
    expect($staff->phone)->toBe('08111111111');
    expect($staff->is_active)->toBeFalse();
});

test('updating linked staff name synchronizes user and active appointment presentations without changing identity', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create();
    $service = Service::factory()->create();
    $user = User::factory()->create(['name' => 'Nama Lama']);
    $user->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => $user->id,
        'name' => 'Nama Lama',
    ]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => Visitor::factory(),
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);
    $originalRoleNames = $user->getRoleNames()->all();

    $this->actingAs($admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => 'Nama Baru',
        'email' => $staff->email,
        'is_active' => true,
        'user_id' => $admin->id,
        'role_id' => 999,
        'permission' => 'users.manage',
    ])->assertRedirect(route('staff.index'));

    expect($staff->fresh()->name)->toBe('Nama Baru')
        ->and($staff->fresh()->user_id)->toBe($user->id)
        ->and($user->fresh()->name)->toBe('Nama Baru')
        ->and($user->getRoleNames()->all())->toBe($originalRoleNames)
        ->and($appointment->fresh()->staff_id)->toBe($staff->id)
        ->and($appointment->fresh()->staff->name)->toBe('Nama Baru');

    $this->actingAs($admin)->get(route('staff.index', ['search' => 'Nama Baru']))->assertInertia(fn (Assert $page) => $page
        ->has('staff.data', 1)
        ->where('staff.data.0.name', 'Nama Baru'));

    $this->actingAs($admin)->get(route('users.index', ['search' => 'Nama Baru']))->assertInertia(fn (Assert $page) => $page
        ->has('users.data', 1)
        ->where('users.data.0.name', 'Nama Baru'));
});

test('linked user update failure rolls back staff changes', function () {
    $position = Position::factory()->create();
    $user = User::factory()->create(['name' => 'Nama Lama']);
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => $user->id,
        'name' => 'Nama Lama',
    ]);
    $event = 'eloquent.updating: '.User::class;

    Event::listen($event, fn () => throw new RuntimeException('Simulated user update failure'));

    try {
        expect(fn () => app(StaffManagementService::class)->update($staff, [
            'name' => 'Nama Baru',
        ]))->toThrow(RuntimeException::class, 'Simulated user update failure');
    } finally {
        Event::forget($event);
    }

    expect($staff->fresh()->name)->toBe('Nama Lama')
        ->and($user->fresh()->name)->toBe('Nama Lama');
});

test('updating unlinked staff name does not alter user accounts', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $unrelatedUser = User::factory()->create(['name' => 'Nama Akun']);
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => null,
        'name' => 'Nama Lama',
    ]);

    $this->actingAs($admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => 'Nama Baru',
        'email' => $staff->email,
        'is_active' => true,
    ])->assertRedirect(route('staff.index'));

    expect($staff->fresh()->name)->toBe('Nama Baru')
        ->and($unrelatedUser->fresh()->name)->toBe('Nama Akun');
});

test('staff detail page shows position relationship', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create(['name' => 'Kepala Bagian']);

    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'name' => 'Budi Santoso',
    ]);

    $response = $this->actingAs($admin)->get(route('staff.show', $staff));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/show')
        ->has('staff.position')
        ->where('staff.position.name', 'Kepala Bagian'),
    );
});

test('administrator can soft delete a staff record', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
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
    $position = Position::factory()->create();
    $staff = Staff::factory()->create(['position_id' => $position->id]);

    $roles = [RoleName::FRONT_OFFICE, RoleName::STAFF, RoleName::REGISTERED_VISITOR];

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        // Cannot create
        $this->actingAs($user)->post(route('staff.store'), [
            'position_id' => $position->id,
            'name' => 'New Staff',
            'email' => 'new@test.com',
        ])->assertForbidden();

        // Cannot update
        $this->actingAs($user)->put(route('staff.update', $staff), [
            'position_id' => $position->id,
            'name' => 'Updated Name',
            'email' => 'updated@test.com',
        ])->assertForbidden();

        // Cannot delete
        $this->actingAs($user)->delete(route('staff.destroy', $staff))->assertForbidden();
    }
});

test('administrator can create staff with multiple assigned services', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create();
    $service1 = Service::factory()->create(['is_active' => true]);
    $service2 = Service::factory()->create(['is_active' => true]);

    $team = presentServiceTeam($service1);
    $team->services()->attach($service2, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $response = $this->actingAs($admin)->post(route('staff.store'), [
        'position_id' => $position->id,
        'team_ids' => [$team->id],
        'name' => 'Staff Multi Layanan',
        'email' => 'multi@kemdiktisaintek.go.id',
        'is_active' => true,
        'services' => [$service1->id, $service2->id],
    ]);

    $response->assertRedirect(route('staff.index'));
    $response->assertSessionHas('success');

    $staff = Staff::where('email', 'multi@kemdiktisaintek.go.id')->firstOrFail();
    expect($staff->services)->toHaveCount(2);
    expect($staff->services->pluck('id')->all())->toContain($service1->id, $service2->id);
});

test('administrator can update staff services via edit form', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $position = Position::factory()->create();
    $service1 = Service::factory()->create(['is_active' => true]);
    $service2 = Service::factory()->create(['is_active' => true]);
    $service3 = Service::factory()->create(['is_active' => true]);

    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'name' => 'Staff Sync Test',
    ]);
    $staff->services()->attach([$service1->id]);

    expect($staff->fresh()->services)->toHaveCount(1);
    $team = presentServiceTeam($service2);
    $team->services()->attach($service3, ['id' => (string) Str::uuid(), 'is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);

    $response = $this->actingAs($admin)->put(route('staff.update', $staff), [
        'position_id' => $position->id,
        'name' => 'Staff Sync Test Updated',
        'email' => $staff->email,
        'is_active' => true,
        'services' => [$service2->id, $service3->id],
    ]);

    $response->assertRedirect(route('staff.index'));
    $response->assertSessionHas('success');

    $freshStaff = $staff->fresh();
    expect($freshStaff->services)->toHaveCount(2);
    expect($freshStaff->services->pluck('id')->all())->toContain($service2->id, $service3->id);
    expect($freshStaff->services->pluck('id')->all())->not->toContain($service1->id);
});

test('staff master data can exist independently without a user account', function () {
    $position = Position::factory()->create();
    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => null,
    ]);

    expect($staff->user_id)->toBeNull();
    expect($staff->user)->toBeNull();

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('staff.show', $staff));
    $response->assertOk();
});

test('deleting a user account decouples and preserves the staff master record', function () {
    $position = Position::factory()->create();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'position_id' => $position->id,
        'user_id' => $user->id,
    ]);

    expect($staff->user_id)->toBe($user->id);

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->delete(route('users.destroy', $user));

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseHas('staff', ['id' => $staff->id]);

    $freshStaff = Staff::find($staff->id);
    expect($freshStaff)->not->toBeNull();
    expect($freshStaff->user_id)->toBeNull();
});
