<?php

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function umAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    return $admin;
}

function umOperationalUser(): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);

    return $user;
}

/** A Staff profile not yet linked to any user. */
function umFreeStaff(): Staff
{
    return Staff::factory()->create(['is_active' => true, 'user_id' => null]);
}

// ── Authorization: only Administrator can manage users ──

test('administrator can view the user directory and detail', function () {
    $admin = umAdmin();
    umOperationalUser();

    $this->actingAs($admin)->get(route('users.index'))->assertOk();
    $this->actingAs($admin)->get(route('users.show', User::orderBy('id')->first()))->assertOk();
});

test('staff cannot access user management', function () {
    $staffProfile = Staff::factory()->create(['is_active' => true]);
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    $staffProfile->update(['user_id' => $staff->id]);

    $target = User::factory()->create();
    $target->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($staff)->get(route('users.index'))->assertForbidden();
    $this->actingAs($staff)->post(route('users.role', $target), ['role' => 'Staff'])->assertForbidden();
});

test('front office cannot access user management', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $target = umOperationalUser();

    $this->actingAs($fo)->get(route('users.index'))->assertForbidden();
    $this->actingAs($fo)->post(route('users.role', $target), ['role' => 'Staff'])->assertForbidden();
});

test('registered visitor cannot access user management', function () {
    $rv = umOperationalUser();
    $target = umOperationalUser();

    $this->actingAs($rv)->get(route('users.index'))->assertForbidden();
    $this->actingAs($rv)->post(route('users.role', $target), ['role' => 'Front Office'])->assertForbidden();
});

// ── Staff enrollment ──

test('registered visitor can be enrolled as staff with a staff profile', function () {
    $admin = umAdmin();
    $target = umOperationalUser();
    $staff = umFreeStaff();

    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($staff->fresh()->user_id)->toBe($target->id);
});

test('staff enrollment without a staff profile is rejected', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Staff',
    ])->assertSessionHasErrors('staff_id');

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
});

test('staff profile already linked to another account is rejected', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $other = User::factory()->create();
    $other->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['is_active' => true, 'user_id' => $other->id]);

    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertSessionHasErrors('staff_id');

    // Target remains a Registered Visitor; profile still owned by $other.
    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
    expect($staff->fresh()->user_id)->toBe($other->id);
});

test('staff enrollment is transactional: role not left changed on failure', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    // staff_id that does not exist → exception → rollback
    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Staff',
        'staff_id' => 'does-not-exist',
    ])->assertSessionHasErrors('staff_id');

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
});

// ── Front Office enrollment ──

test('registered visitor can be enrolled as front office without a staff profile', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Front Office',
    ])->assertRedirect();

    expect($target->fresh()->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
    expect($target->fresh()->staff)->toBeNull();
    expect(Staff::count())->toBe(0);
});

test('changing staff to front office detaches the staff profile link', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

    $this->actingAs($admin)->post(route('users.role', $user), [
        'role' => 'Front Office',
    ])->assertRedirect();

    expect($user->fresh()->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
    // Profile kept as master data, link detached.
    expect($staff->fresh()->user_id)->toBeNull();
    expect(Staff::count())->toBe(1);
});

// ── Role safety ──

test('administrator role cannot be changed via enrollment', function () {
    $admin = umAdmin();
    $target = User::factory()->create();
    $target->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Registered Visitor',
    ])->assertSessionHasErrors('role');

    expect($target->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();
});

test('invalid roles are rejected', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->post(route('users.role', $target), [
        'role' => 'Management',
    ])->assertSessionHasErrors('role');

    expect($target->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
});

// ── Integrity: unique staff.user_id at the database boundary ──

test('database rejects linking the same staff profile to two users', function () {
    $admin = umAdmin();
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $staff = umFreeStaff();

    $this->actingAs($admin)->post(route('users.role', $userA), [
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('users.role', $userB), [
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertSessionHasErrors('staff_id');

    expect($staff->fresh()->user_id)->toBe($userA->id);
    expect($userB->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
});

test('a detached staff profile can be re-enrolled to another user', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    // Enroll user A, then move to Front Office (detaches), then enroll user B.
    $this->actingAs($admin)->post(route('users.role', $userA), [
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('users.role', $userA), [
        'role' => 'Front Office',
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('users.role', $userB), [
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    expect($staff->fresh()->user_id)->toBe($userB->id);
    expect($userA->fresh()->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
});

// ── Admin user edit (account data, role, staff link, password) ──

test('administrator can open the user edit form', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->get(route('users.edit', $target))->assertOk();
});

test('administrator can update name and email', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => 'Nama Baru',
        'email' => 'baru@example.com',
        'role' => 'Registered Visitor',
    ])->assertRedirect(route('users.show', $target));

    expect($target->fresh()->name)->toBe('Nama Baru');
    expect($target->fresh()->email)->toBe('baru@example.com');
});

test('email update keeps unique validation ignoring the edited user', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Registered Visitor',
    ])->assertRedirect();

    $other = User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => 'taken@example.com',
        'role' => 'Registered Visitor',
    ])->assertSessionHasErrors('email');
});

test('administrator can change role via edit', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Front Office',
    ])->assertRedirect();

    expect($target->fresh()->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
});

test('registered visitor can be enrolled as staff with an existing profile via edit', function () {
    $admin = umAdmin();
    $target = umOperationalUser();
    $staff = umFreeStaff();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($staff->fresh()->user_id)->toBe($target->id);
});

test('front office can be enrolled as staff with an existing profile via edit', function () {
    $admin = umAdmin();
    $target = User::factory()->create();
    $target->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = umFreeStaff();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($staff->fresh()->user_id)->toBe($target->id);
});

test('staff to front office via edit detaches the staff profile link', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

    $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'role' => 'Front Office',
    ])->assertRedirect();

    expect($user->fresh()->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
    expect($staff->fresh()->user_id)->toBeNull();
    expect(Staff::count())->toBe(1);
});

test('staff to registered visitor via edit detaches the staff profile link', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

    $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'role' => 'Registered Visitor',
    ])->assertRedirect();

    expect($user->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
    expect($staff->fresh()->user_id)->toBeNull();
});

test('editing a staff user keeps the staff profile link', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

    $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => 'Nama Pegawai Baru',
        'email' => $user->email,
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    expect($user->fresh()->name)->toBe('Nama Pegawai Baru');
    expect($staff->fresh()->user_id)->toBe($user->id);
});

test('staff edit without a staff profile is rejected', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Staff',
    ])->assertSessionHasErrors('staff_id');

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
});

test('duplicate staff profile on edit is rejected', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $other = User::factory()->create();
    $other->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['is_active' => true, 'user_id' => $other->id]);

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertSessionHasErrors('staff_id');

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
    expect($staff->fresh()->user_id)->toBe($other->id);
});

test('invalid staff id on edit is rejected', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Staff',
        'staff_id' => 'does-not-exist',
    ])->assertSessionHasErrors('staff_id');

    expect($target->fresh()->hasRole(RoleName::STAFF->value))->toBeFalse();
});

test('an administrator cannot be demoted via edit', function () {
    $admin = umAdmin();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $other = User::factory()->create();
    $other->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->put(route('users.update', $other), [
        'name' => $other->name,
        'email' => $other->email,
        'role' => 'Front Office',
    ])->assertSessionHasErrors('role');

    expect($other->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();
});

test('password can be changed via edit and is never serialized', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Registered Visitor',
        'password' => 'secretpass123',
        'password_confirmation' => 'secretpass123',
    ])->assertRedirect();

    expect(Hash::check('secretpass123', $target->fresh()->password))->toBeTrue();
    expect($target->fresh()->password)->not->toBe('secretpass123');

    // Old password no longer valid.
    $this->assertFalse(Hash::check('old-password', $target->fresh()->password));
});

test('empty password on edit keeps the existing password', function () {
    $admin = umAdmin();
    $target = umOperationalUser();
    $original = $target->password;

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Registered Visitor',
    ])->assertRedirect();

    expect($target->fresh()->password)->toBe($original);
});

// ── Authorization on edit/update endpoints ──

test('staff cannot edit or update users', function () {
    $staffProfile = Staff::factory()->create(['is_active' => true]);
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    $staffProfile->update(['user_id' => $staff->id]);

    $target = umOperationalUser();

    $this->actingAs($staff)->get(route('users.edit', $target))->assertForbidden();
    $this->actingAs($staff)->put(route('users.update', $target), [
        'name' => 'x', 'email' => $target->email, 'role' => 'Registered Visitor',
    ])->assertForbidden();
});

test('front office cannot edit or update users', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $target = umOperationalUser();

    $this->actingAs($fo)->get(route('users.edit', $target))->assertForbidden();
    $this->actingAs($fo)->put(route('users.update', $target), [
        'name' => 'x', 'email' => $target->email, 'role' => 'Registered Visitor',
    ])->assertForbidden();
});

test('registered visitor cannot edit or update users', function () {
    $rv = umOperationalUser();
    $target = umOperationalUser();

    $this->actingAs($rv)->get(route('users.edit', $target))->assertForbidden();
    $this->actingAs($rv)->put(route('users.update', $target), [
        'name' => 'x', 'email' => $target->email, 'role' => 'Registered Visitor',
    ])->assertForbidden();
});
