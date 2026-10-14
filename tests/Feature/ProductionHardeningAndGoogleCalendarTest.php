<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Database\Seeders\DevelopmentSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

/**
 * Helper to mock Google Socialite driver and returned user.
 */
function mockHardeningSocialiteUser(
    string $id = 'google-id-hardening',
    string $email = 'admin.oauth@example.com',
    string $name = 'Admin OAuth'
): void {
    $abstractUser = Mockery::mock(SocialiteUser::class);
    $abstractUser->shouldReceive('getId')->andReturn($id);
    $abstractUser->shouldReceive('getEmail')->andReturn($email);
    $abstractUser->shouldReceive('getName')->andReturn($name);

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('user')->andReturn($abstractUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

/*
|--------------------------------------------------------------------------
| Test 1 & 2: OAuth Role Preservation & Seeder Safety
|--------------------------------------------------------------------------
*/

test('existing administrator login via google oauth preserves administrator role', function () {
    $admin = User::factory()->create([
        'name' => 'Existing Admin User',
        'email' => 'admin.oauth@example.com',
    ]);
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    expect($admin->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($admin->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();

    mockHardeningSocialiteUser('google-admin-1', 'admin.oauth@example.com', 'Existing Admin User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($admin);
    $freshAdmin = $admin->fresh();

    expect($freshAdmin->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($freshAdmin->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse()
        ->and($freshAdmin->roles)->toHaveCount(1);
});

test('production seeder and development seeder do not downgrade existing user roles', function () {
    $user = User::factory()->create([
        'email' => 'custom.admin@example.com',
        'name' => 'Custom Admin',
    ]);
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    expect($user->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();

    // Run ProductionSeeder
    $this->seed(ProductionSeeder::class);
    expect($user->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($user->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();

    // Run DevelopmentSeeder
    $this->seed(DevelopmentSeeder::class);
    expect($user->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue()
        ->and($user->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();
});

test('production seeder does not create dummy development users', function () {
    // Clear users table
    DB::table('users')->delete();

    $this->seed(ProductionSeeder::class);

    // Initial admin should exist
    expect(User::where('email', 'admin@ditdaya.kemdiktisaintek.go.id')->exists())->toBeTrue();

    // Dummy staff, front office, and demo visitors must not exist
    expect(User::where('email', 'frontoffice@ditdaya.kemdiktisaintek.go.id')->exists())->toBeFalse()
        ->and(User::where('email', 'pegawai1@ditdaya.kemdiktisaintek.go.id')->exists())->toBeFalse()
        ->and(User::where('email', 'pengunjung@ditdaya.kemdiktisaintek.go.id')->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Test 4 - 7: Google Calendar Authorization Protection
|--------------------------------------------------------------------------
*/

test('administrator with google-calendar.manage can access google calendar settings', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    expect($admin->can(PermissionName::GoogleCalendarManage->value))->toBeTrue();

    $response = $this->actingAs($admin)->get(route('google-calendar.edit'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('settings/google-calendar')
        ->has('enabled')
        ->has('configured')
        ->has('calendarId')
        ->has('timezone')
    );
});

test('front office cannot access google calendar settings and gets 403', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($fo)->get(route('google-calendar.edit'));

    $response->assertForbidden();
});

test('staff cannot access google calendar settings and gets 403', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $response = $this->actingAs($staff)->get(route('google-calendar.edit'));

    $response->assertForbidden();
});

test('visitor cannot access google calendar settings and gets 403', function () {
    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $response = $this->actingAs($visitor)->get(route('google-calendar.edit'));

    $response->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Test 8: auth.can.manageGoogleCalendar shared inertia capability
|--------------------------------------------------------------------------
*/

test('auth.can.manageGoogleCalendar capability is only true for administrator with permission', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = User::factory()->create()->assignRole(RoleName::STAFF->value);

    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'identification_number' => '3273012345678901',
        'identification_type' => 'NIK',
        'gender' => 'L',
        'phone' => '081234567890',
        'institution_name' => 'Ditdaya',
        'address' => 'Jakarta',
    ]);

    // Test Admin
    $this->actingAs($admin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', true));

    // Test Front Office
    $this->actingAs($fo)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', false));

    // Test Staff
    $this->actingAs($staff)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', false));

    // Test Visitor
    $this->actingAs($visitorUser)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.can.manageGoogleCalendar', false));
});

/*
|--------------------------------------------------------------------------
| Test 9 - 12: Settings Navigation & Appearance Deprecation
|--------------------------------------------------------------------------
*/

test('administrator can access settings and receives profile with calendar capability', function () {
    $admin = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR->value);

    // /settings redirects to /settings/profile
    $this->actingAs($admin)->get('/settings')
        ->assertRedirect('/settings/profile');

    $response = $this->actingAs($admin)->get('/settings/profile');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('settings/profile')
        ->where('auth.can.manageGoogleCalendar', true)
    );
});

test('front office and staff can access settings but cannot manage calendar', function (RoleName $role) {
    $user = User::factory()->create(['email_verified_at' => now()])->assignRole($role->value);

    $this->actingAs($user)->get('/settings')
        ->assertRedirect('/settings/profile');

    $response = $this->actingAs($user)->get('/settings/profile');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('settings/profile')
        ->where('auth.can.manageGoogleCalendar', false)
    );
})->with([
    RoleName::FRONT_OFFICE,
    RoleName::STAFF,
]);

test('direct access to settings/appearance returns 404 and not 500', function () {
    $admin = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get('/settings/appearance')
        ->assertNotFound();

    expect(Route::has('appearance.edit'))->toBeFalse();
});
