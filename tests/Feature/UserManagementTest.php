<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Position;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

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

/** A Registered Visitor user with a linked Visitor profile. */
function umVisitorUser(): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $user->visitor()->create(Visitor::factory()->make(['user_id' => null])->toArray());

    return $user;
}

/** A Staff user linked to an existing Staff profile. */
function umStaffUser(): User
{
    $staff = umFreeStaff();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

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

// ── Personal data (visitor profile) via edit ──

test('administrator can edit a visitor profile phone, address, institution, and gender', function () {
    $admin = umAdmin();
    $target = umVisitorUser();
    $visitor = $target->visitor;

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Registered Visitor',
        'phone' => '081234567890',
        'address' => 'Jl. Merdeka No. 1',
        'institution_name' => 'Universitas Contoh',
        'gender' => 'P',
    ])->assertRedirect(route('users.show', $target));

    expect($visitor->fresh()->phone)->toBe('081234567890');
    expect($visitor->fresh()->address)->toBe('Jl. Merdeka No. 1');
    expect($visitor->fresh()->institution_name)->toBe('Universitas Contoh');
    expect($visitor->fresh()->gender)->toBe('P');
});

test('personal data update never touches identity numbers', function () {
    $admin = umAdmin();
    $target = umVisitorUser();
    $visitor = $target->visitor;

    $originalType = $visitor->identification_type;
    $originalNumber = $visitor->identification_number;

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Registered Visitor',
        'phone' => '081234567890',
        'identification_type' => 'NUPTK',
        'identification_number' => '9999999999999999',
        'institution_name' => 'Instansi Baru',
    ])->assertRedirect();

    expect($visitor->fresh()->identification_type)->toBe($originalType);
    expect($visitor->fresh()->identification_number)->toBe($originalNumber);
});

test('personal data update never creates a profile for a user without one', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => $target->email,
        'role' => 'Registered Visitor',
        'phone' => '081234567890',
    ])->assertRedirect();

    expect($target->fresh()->visitor)->toBeNull();
    expect($target->fresh()->staff)->toBeNull();
});

test('editing a staff user keeps staff master data unchanged', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);

    $originalStaffName = $staff->name;
    $originalStaffEmail = $staff->email;

    $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => 'Nama Akun Baru',
        'email' => $user->email,
        'role' => 'Staff',
        'staff_id' => $staff->id,
        'phone' => '081234567890',
    ])->assertRedirect();

    expect($user->fresh()->name)->toBe('Nama Akun Baru');
    expect($staff->fresh()->name)->toBe($originalStaffName);
    expect($staff->fresh()->email)->toBe($originalStaffEmail);
    expect($staff->fresh()->user_id)->toBe($user->id);
});

// ── Email verification reset ──

test('changing a user email resets verification', function () {
    $admin = umAdmin();
    $target = User::factory()->create(['email_verified_at' => now()]);
    $target->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($admin)->put(route('users.update', $target), [
        'name' => $target->name,
        'email' => 'baru@example.com',
        'role' => 'Registered Visitor',
    ])->assertRedirect();

    expect($target->fresh()->email)->toBe('baru@example.com');
    expect($target->fresh()->email_verified_at)->toBeNull();
});

// ── Create user ──

test('administrator can open the create form and post a user', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->get(route('users.create'))->assertOk();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Pengguna Baru',
        'email' => 'baru@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Front Office',
    ])->assertRedirect();

    $user = User::where('email', 'baru@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
});

test('staff cannot access the create form', function () {
    $staff = umStaffUser();

    $this->actingAs($staff)->get(route('users.create'))->assertForbidden();
    $this->actingAs($staff)->post(route('users.store'), [
        'name' => 'x', 'email' => 'x@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Front Office',
    ])->assertForbidden();
});

test('front office cannot access the create form', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($fo)->get(route('users.create'))->assertForbidden();
    $this->actingAs($fo)->post(route('users.store'), [
        'name' => 'x', 'email' => 'x@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Front Office',
    ])->assertForbidden();
});

test('registered visitor cannot access the create form', function () {
    $rv = umOperationalUser();

    $this->actingAs($rv)->get(route('users.create'))->assertForbidden();
    $this->actingAs($rv)->post(route('users.store'), [
        'name' => 'x', 'email' => 'x@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Front Office',
    ])->assertForbidden();
});

test('administrator can create an administrator account', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Admin Baru',
        'email' => 'admin2@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Administrator',
    ])->assertRedirect();

    $user = User::where('email', 'admin2@example.com')->first();
    expect($user->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();
});

test('administrator can create a front office account without a staff profile', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Operator FO',
        'email' => 'fo@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Front Office',
    ])->assertRedirect();

    $user = User::where('email', 'fo@example.com')->first();
    expect($user->hasRole(RoleName::FRONT_OFFICE->value))->toBeTrue();
    expect($user->staff)->toBeNull();
    expect(Staff::count())->toBe(0);
});

test('administrator can create a staff account linked to an existing staff profile', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $staffCount = Staff::count();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Pegawai Baru',
        'email' => 'pegawai@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertRedirect();

    $user = User::where('email', 'pegawai@example.com')->first();
    expect($user->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($staff->fresh()->user_id)->toBe($user->id);
    // Master data is reused, never duplicated.
    expect(Staff::count())->toBe($staffCount);
});

test('staff creation without a staff profile is rejected', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Tanpa Profil',
        'email' => 'tanpa@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Staff',
    ])->assertSessionHasErrors('staff_id');

    expect(User::where('email', 'tanpa@example.com')->exists())->toBeFalse();
});

test('invalid staff id on create is rejected', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Salah Profil',
        'email' => 'salah@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Staff',
        'staff_id' => 'does-not-exist',
    ])->assertSessionHasErrors('staff_id');

    expect(User::where('email', 'salah@example.com')->exists())->toBeFalse();
});

test('already-linked staff profile on create is rejected', function () {
    $admin = umAdmin();
    $other = User::factory()->create();
    $other->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['is_active' => true, 'user_id' => $other->id]);

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Dobel',
        'email' => 'dobel@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Staff',
        'staff_id' => $staff->id,
    ])->assertSessionHasErrors('staff_id');

    expect(User::where('email', 'dobel@example.com')->exists())->toBeFalse();
    expect($staff->fresh()->user_id)->toBe($other->id);
});

test('failed staff enrollment rolls back user creation', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Rollback',
        'email' => 'rollback@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Staff',
        'staff_id' => 'does-not-exist',
    ])->assertSessionHasErrors('staff_id');

    expect(User::where('email', 'rollback@example.com')->exists())->toBeFalse();
});

test('administrator can create a registered visitor account without staff profile', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Pengunjung Baru',
        'email' => 'rv@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Registered Visitor',
    ])->assertRedirect();

    $user = User::where('email', 'rv@example.com')->first();
    expect($user->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
    expect($user->staff)->toBeNull();
    expect(Staff::count())->toBe(0);
});

test('create validation: duplicate email, missing name/email/password, password mismatch, invalid role, Management rejected', function () {
    $admin = umAdmin();
    User::factory()->create(['email' => 'taken@example.com']);

    // Duplicate email.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'x', 'email' => 'taken@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Front Office',
    ])->assertSessionHasErrors('email');

    // Missing name.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => '', 'email' => 'a@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Front Office',
    ])->assertSessionHasErrors('name');

    // Invalid email.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'x', 'email' => 'bukan-email', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Front Office',
    ])->assertSessionHasErrors('email');

    // Missing password.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'x', 'email' => 'b@example.com', 'password' => '',
        'password_confirmation' => '', 'role' => 'Front Office',
    ])->assertSessionHasErrors('password');

    // Password confirmation mismatch.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'x', 'email' => 'c@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'berbeda', 'role' => 'Front Office',
    ])->assertSessionHasErrors('password');

    // Invalid role.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'x', 'email' => 'd@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Guest',
    ])->assertSessionHasErrors('role');

    // Management role is rejected.
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'x', 'email' => 'e@example.com', 'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123', 'role' => 'Management',
    ])->assertSessionHasErrors('role');

    expect(User::where('email', 'e@example.com')->exists())->toBeFalse();
});

test('create user password is hashed and never returned to the client', function () {
    $admin = umAdmin();

    $response = $this->actingAs($admin)->get(route('users.create'))->assertOk();
    $response->assertDontSee('rahasia123');

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Hash',
        'email' => 'hash@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => 'Front Office',
    ])->assertRedirect();

    $user = User::where('email', 'hash@example.com')->first();
    expect(Hash::check('rahasia123', $user->password))->toBeTrue();
    expect($user->password)->not->toBe('rahasia123');
});

// ── Position integration & validation for Staff ──

test('creating a staff user requires position_id when staff_id is not provided', function () {
    $admin = umAdmin();

    $response = $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Pegawai Tanpa Jabatan',
        'email' => 'staff-no-pos@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => RoleName::STAFF->value,
    ]);

    $response->assertSessionHasErrors(['position_id' => 'Jabatan wajib dipilih.']);
});

test('creating a staff user with position_id persists staff profile with position relation', function () {
    $admin = umAdmin();
    $position = Position::factory()->create(['name' => 'Pranata Komputer Ahli Muda']);

    $response = $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Pegawai Baru',
        'email' => 'staff-with-pos@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => RoleName::STAFF->value,
        'position_id' => $position->id,
    ]);

    $response->assertRedirect();

    $user = User::where('email', 'staff-with-pos@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($user->staff)->not->toBeNull();
    expect($user->staff->position_id)->toBe($position->id);
    expect($user->staff->position->name)->toBe('Pranata Komputer Ahli Muda');
});

test('creating a registered visitor does not require position_id', function () {
    $admin = umAdmin();

    $response = $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Pengunjung Luar',
        'email' => 'visitor-no-pos@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'role' => RoleName::REGISTERED_VISITOR->value,
    ]);

    $response->assertRedirect();
    $user = User::where('email', 'visitor-no-pos@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
});

test('updating a staff user requires position_id and updates position relation', function () {
    $admin = umAdmin();
    $position1 = Position::factory()->create(['name' => 'Jabatan A']);
    $position2 = Position::factory()->create(['name' => 'Jabatan B']);

    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    Staff::factory()->create([
        'user_id' => $user->id,
        'position_id' => $position1->id,
    ]);

    // Updating without position_id fails
    $failResponse = $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'role' => RoleName::STAFF->value,
        'position_id' => '',
    ]);
    $failResponse->assertSessionHasErrors(['position_id' => 'Jabatan wajib dipilih.']);

    // Updating with position_id succeeds
    $successResponse = $this->actingAs($admin)->put(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'role' => RoleName::STAFF->value,
        'position_id' => $position2->id,
    ]);
    $successResponse->assertRedirect();
    expect($user->fresh()->staff->position_id)->toBe($position2->id);
});

test('inertia shared props include managePositions capability for administrator', function () {
    $admin = umAdmin();
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.managePositions', true)
        );

    $this->actingAs($staff)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.managePositions', false)
        );
});

// ── Delete user & Protection ──

test('administrator can open user edit form with positions and staff relations without 500 error', function () {
    $admin = umAdmin();
    $position = Position::factory()->create(['name' => 'Pranata Humas']);
    $staff = Staff::factory()->create(['position_id' => $position->id, 'is_active' => true]);
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $staffUser->id]);

    $this->actingAs($admin)->get(route('users.edit', $staffUser))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/edit')
            ->has('positions')
            ->has('staffOptions')
            ->where('user.id', $staffUser->id)
        );
});

test('administrator can delete an operational user', function () {
    $admin = umAdmin();
    $target = umOperationalUser();

    $this->actingAs($admin)->delete(route('users.destroy', $target))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', 'Pengguna berhasil dihapus.');

    expect(User::find($target->id))->toBeNull();
});

test('administrator deleting a staff user keeps staff master data and detaches user_id', function () {
    $admin = umAdmin();
    $staff = umFreeStaff();
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $staffUser->id]);

    $staffCount = Staff::count();

    $this->actingAs($admin)->delete(route('users.destroy', $staffUser))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', 'Pengguna berhasil dihapus.');

    expect(User::find($staffUser->id))->toBeNull();
    expect(Staff::count())->toBe($staffCount);
    expect($staff->fresh()->user_id)->toBeNull();
});

test('administrator deleting a visitor user keeps visitor master data and detaches user_id', function () {
    $admin = umAdmin();
    $visitorUser = umVisitorUser();
    $visitor = $visitorUser->visitor;

    $visitorCount = Visitor::count();

    $this->actingAs($admin)->delete(route('users.destroy', $visitorUser))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', 'Pengguna berhasil dihapus.');

    expect(User::find($visitorUser->id))->toBeNull();
    expect(Visitor::count())->toBe($visitorCount);
    expect($visitor->fresh()->user_id)->toBeNull();
});

test('administrator cannot delete own account', function () {
    $admin = umAdmin();

    $this->actingAs($admin)->delete(route('users.destroy', $admin))
        ->assertRedirect()
        ->assertSessionHas('error', 'Anda tidak dapat menghapus akun Anda sendiri.');

    expect(User::find($admin->id))->not->toBeNull();
});

test('administrator cannot delete the last administrator', function () {
    $admin = umAdmin();
    // Only $admin exists as Administrator
    $otherAdmin = User::factory()->create();
    $otherAdmin->assignRole(RoleName::ADMINISTRATOR->value);

    // Now there are 2 administrators. Delete one:
    $this->actingAs($admin)->delete(route('users.destroy', $otherAdmin))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', 'Pengguna berhasil dihapus.');

    expect(User::find($otherAdmin->id))->toBeNull();

    // Now only $admin is the sole Administrator. Creating another user and acting as that user cannot delete the last admin if count <= 1:
    $targetOnlyAdmin = User::factory()->create();
    $targetOnlyAdmin->assignRole(RoleName::ADMINISTRATOR->value);
    // Delete the first admin so targetOnlyAdmin is the only one
    $admin->delete();

    $otherUser = User::factory()->create();
    $otherUser->givePermissionTo(PermissionName::USERS_DELETE->value);

    $this->actingAs($otherUser)->delete(route('users.destroy', $targetOnlyAdmin))
        ->assertRedirect()
        ->assertSessionHas('error', 'Tidak dapat menghapus Administrator terakhir.');

    expect(User::find($targetOnlyAdmin->id))->not->toBeNull();
});

test('staff cannot delete users', function () {
    $staff = umStaffUser();
    $target = umOperationalUser();

    $this->actingAs($staff)->delete(route('users.destroy', $target))
        ->assertForbidden();

    expect(User::find($target->id))->not->toBeNull();
});

test('front office cannot delete users', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    $target = umOperationalUser();

    $this->actingAs($fo)->delete(route('users.destroy', $target))
        ->assertForbidden();

    expect(User::find($target->id))->not->toBeNull();
});

test('registered visitor cannot delete users', function () {
    $rv = umOperationalUser();
    $target = umOperationalUser();

    $this->actingAs($rv)->delete(route('users.destroy', $target))
        ->assertForbidden();

    expect(User::find($target->id))->not->toBeNull();
});

test('unauthenticated user cannot delete users', function () {
    $target = umOperationalUser();

    $this->delete(route('users.destroy', $target))
        ->assertRedirect(route('login'));

    expect(User::find($target->id))->not->toBeNull();
});
