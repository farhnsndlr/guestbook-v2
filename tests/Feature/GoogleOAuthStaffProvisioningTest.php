<?php

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);
});

test('google oauth user diubah menjadi Staff menghasilkan record Staff', function () {
    // Simulasikan user Google OAuth yang baru terdaftar (default: Registered Visitor)
    $oauthUser = User::factory()->create([
        'name' => 'Pegawai Baru Google',
        'email' => 'pegawai.baru@ditdaya.kemdiktisaintek.go.id',
    ]);
    $oauthUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    expect(Staff::where('user_id', $oauthUser->id)->exists())->toBeFalse();

    // Admin mengubah role user menjadi Staff
    $response = $this->actingAs($this->admin)->post(route('users.role', $oauthUser), [
        'role' => RoleName::STAFF->value,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    $oauthUser->refresh();
    expect($oauthUser->hasRole(RoleName::STAFF->value))->toBeTrue();

    // Staff record otomatis ter-provision
    $staff = Staff::where('user_id', $oauthUser->id)->first();
    expect($staff)->not->toBeNull()
        ->and($staff->name)->toBe('Pegawai Baru Google')
        ->and($staff->email)->toBe('pegawai.baru@ditdaya.kemdiktisaintek.go.id')
        ->and($staff->is_active)->toBeTrue();
});

test('staff baru muncul di halaman admin Pegawai', function () {
    $oauthUser = User::factory()->create([
        'name' => 'Dharmawan Staf Baru',
        'email' => 'dharmawan@ditdaya.kemdiktisaintek.go.id',
    ]);
    $oauthUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    // Ubah role menjadi Staff
    $this->actingAs($this->admin)->post(route('users.role', $oauthUser), [
        'role' => RoleName::STAFF->value,
    ])->assertRedirect();

    // Admin buka menu Pegawai
    $response = $this->actingAs($this->admin)->get(route('staff.index', ['search' => 'Dharmawan']));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('staff/index')
        ->has('staff.data', 1)
        ->where('staff.data.0.name', 'Dharmawan Staf Baru')
        ->where('staff.data.0.email', 'dharmawan@ditdaya.kemdiktisaintek.go.id')
        ->where('staff.data.0.user.id', $oauthUser->id)
    );
});

test('staff tanpa profile tidak menyebabkan error', function () {
    // User bertitel Staff tetapi tidak memiliki record staff
    $userWithoutStaff = User::factory()->create([
        'name' => 'Staf Tanpa Profile',
        'email' => 'tanpa.profile@example.com',
    ]);
    $userWithoutStaff->assignRole(RoleName::STAFF->value);

    // Halaman index staff tidak boleh crash
    $response = $this->actingAs($this->admin)->get(route('staff.index'));
    $response->assertOk();

    // Halaman user management tidak boleh crash
    $userResponse = $this->actingAs($this->admin)->get(route('users.index'));
    $userResponse->assertOk();
});

test('existing Staff tidak terduplikasi', function () {
    $existingStaff = Staff::factory()->create([
        'name' => 'Staf Lama Ditdaya',
        'email' => 'staflama@ditdaya.kemdiktisaintek.go.id',
        'user_id' => null,
    ]);

    $oauthUser = User::factory()->create([
        'name' => 'Staf Lama Ditdaya',
        'email' => 'staflama@ditdaya.kemdiktisaintek.go.id',
    ]);
    $oauthUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    // Assign role Staff
    $this->actingAs($this->admin)->post(route('users.role', $oauthUser), [
        'role' => RoleName::STAFF->value,
    ])->assertRedirect();

    // Jumlah record dengan email ini harus tetap 1, dan ter-link ke user
    expect(Staff::where('email', 'staflama@ditdaya.kemdiktisaintek.go.id')->count())->toBe(1);

    $existingStaff->refresh();
    expect($existingStaff->user_id)->toBe($oauthUser->id);

    // Panggilan kedua tidak boleh duplicate
    $this->actingAs($this->admin)->post(route('users.role', $oauthUser), [
        'role' => RoleName::STAFF->value,
    ])->assertRedirect();

    expect(Staff::where('email', 'staflama@ditdaya.kemdiktisaintek.go.id')->count())->toBe(1);
    expect(Staff::where('user_id', $oauthUser->id)->count())->toBe(1);
});
