<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('profile page is displayed for regular user', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('settings/profile')
    );
});

test('visitor sees visitor profile layout', function () {
    $user = User::factory()->create(['email' => 'oauth@example.com']);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id, 'email' => 'oauth@example.com']);

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('settings/profile-visitor')
        ->where('visitorProfile.email', 'oauth@example.com')
    );
});

test('leadership secretary sees secretary profile layout', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('settings/profile')
        ->where('layout_variant', 'secretary')
    );
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors([
            'password' => 'Kata sandi yang Anda masukkan salah.',
        ])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('password is required to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => '',
        ]);

    $response
        ->assertSessionHasErrors([
            'password' => 'Kata sandi wajib diisi untuk mengonfirmasi penghapusan akun.',
        ])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('registered visitor can delete their account', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('visitor can update their visitor profile with valid 16-digit NIK or NUPTK including leading zeros', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.visitor.update'), [
            'email' => $user->email,
            'gender' => 'L',
            'phone' => '081234567890',
            'identification_type' => 'NIK',
            'identification_number' => '0123456789012345',
            'institution_name' => 'Universitas Indonesia',
            'address' => 'Jl. Salemba Raya No. 4',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $visitor->refresh();
    expect($visitor->identification_number)->toBe('0123456789012345');
    expect($visitor->identification_type)->toBe('NIK');
    expect($visitor->institution_name)->toBe('Universitas Indonesia');
});

test('visitor profile update fails when identification number is not 16 digits', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.visitor.update'), [
            'email' => $user->email,
            'gender' => 'L',
            'phone' => '081234567890',
            'identification_type' => 'NUPTK',
            'identification_number' => '12345',
            'institution_name' => 'Universitas Indonesia',
            'address' => 'Jl. Salemba Raya No. 4',
        ]);

    $response->assertSessionHasErrors('identification_number');
});
