<?php

use App\Enums\RoleName;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

/**
 * Helper to mock Google Socialite driver and returned user.
 */
function mockSocialiteUser(
    string $id = 'google-id-12345',
    string $email = 'visitor@example.com',
    string $name = 'Google Visitor'
): void {
    $abstractUser = Mockery::mock(SocialiteUser::class);
    $abstractUser->shouldReceive('getId')->andReturn($id);
    $abstractUser->shouldReceive('getEmail')->andReturn($email);
    $abstractUser->shouldReceive('getName')->andReturn($name);

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('user')->andReturn($abstractUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

test('google redirect route initiates OAuth redirect with correct redirect uri', function () {
    $response = $this->get(route('auth.google'));

    $response->assertRedirect();
    $location = (string) $response->headers->get('Location');
    expect($location)->toContain('accounts.google.com')
        ->and($location)->toContain('redirect_uri='.urlencode(config('services.google.redirect')));
});

test('existing social account can authenticate successfully', function () {
    $user = User::factory()->create(['name' => 'Existing User', 'email' => 'existing@example.com']);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-existing-id-1',
    ]);

    mockSocialiteUser('google-existing-id-1', 'existing@example.com', 'Existing User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('existing google account login does not modify email_verified_at', function () {
    $verifiedAt = now()->subDays(10);
    $user = User::factory()->create([
        'name' => 'Existing Social User',
        'email' => 'social@example.com',
        'email_verified_at' => $verifiedAt,
    ]);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-existing-social-1',
    ]);

    mockSocialiteUser('google-existing-social-1', 'social@example.com', 'Existing Social User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    $refreshedUser = $user->fresh();
    expect($refreshedUser->email_verified_at->toIso8601String())->toBe($verifiedAt->toIso8601String());
});

test('existing social account preserves user existing role upon login', function () {
    $admin = User::factory()->create(['name' => 'Admin User', 'email' => 'admin@example.com']);
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    SocialAccount::create([
        'user_id' => $admin->id,
        'provider' => 'google',
        'provider_id' => 'google-admin-id-1',
    ]);

    mockSocialiteUser('google-admin-id-1', 'admin@example.com', 'Admin User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($admin);
    expect($admin->fresh()->hasRole(RoleName::ADMINISTRATOR->value))->toBeTrue();
    expect($admin->fresh()->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('existing social account with leadership secretary role redirects to leadership correspondences', function () {
    $secretary = User::factory()->create(['name' => 'Secretary User', 'email' => 'secretary@example.com']);
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    SocialAccount::create([
        'user_id' => $secretary->id,
        'provider' => 'google',
        'provider_id' => 'google-secretary-id-1',
    ]);

    mockSocialiteUser('google-secretary-id-1', 'secretary@example.com', 'Secretary User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($secretary);
    expect($secretary->fresh()->hasRole(RoleName::LEADERSHIP_SECRETARY->value))->toBeTrue();
    $response->assertRedirect(route('secretary.dashboard', absolute: false));
});

test('existing social account with leadership secretary role discards stale janji-temu intended url and redirects to secretary dashboard', function () {
    $secretary = User::factory()->create(['name' => 'Secretary User', 'email' => 'secretary@example.com']);
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    SocialAccount::create([
        'user_id' => $secretary->id,
        'provider' => 'google',
        'provider_id' => 'google-secretary-intended-1',
    ]);

    $this->withSession(['url.intended' => url('/janji-temu')]);

    mockSocialiteUser('google-secretary-intended-1', 'secretary@example.com', 'Secretary User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($secretary);
    expect($secretary->fresh()->hasRole(RoleName::LEADERSHIP_SECRETARY->value))->toBeTrue();
    $response->assertRedirect(route('secretary.dashboard', absolute: false));
    $response->assertSessionMissing('url.intended');
});

test('linking google account to existing email with leadership secretary role redirects to secretary dashboard', function () {
    $secretary = User::factory()->create(['name' => 'Existing Secretary', 'email' => 'sec@example.com']);
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->withSession(['url.intended' => url('/janji-temu')]);

    mockSocialiteUser('google-new-sec-link', 'sec@example.com', 'Existing Secretary');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($secretary);
    $response->assertRedirect(route('secretary.dashboard', absolute: false));
    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $secretary->id,
        'provider' => 'google',
        'provider_id' => 'google-new-sec-link',
    ]);
});

test('new google account with existing email performs account linking without creating duplicate user', function () {
    $originalPassword = Hash::make('secret-existing-password');
    $user = User::factory()->create([
        'name' => 'Existing Staff',
        'email' => 'staff@example.com',
        'password' => $originalPassword,
    ]);
    $user->assignRole(RoleName::STAFF->value);

    expect(SocialAccount::count())->toBe(0);

    mockSocialiteUser('google-new-id-999', 'staff@example.com', 'Existing Staff');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard', absolute: false));

    // Verify SocialAccount is created and linked
    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-new-id-999',
    ]);

    // Verify no duplicate User or Visitor is created
    expect(User::where('email', 'staff@example.com')->count())->toBe(1);
    expect(Visitor::where('user_id', $user->id)->count())->toBe(0);

    // Verify role and password are not modified
    $refreshedUser = $user->fresh();
    expect($refreshedUser->hasRole(RoleName::STAFF->value))->toBeTrue();
    expect($refreshedUser->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeFalse();
    expect($refreshedUser->password)->toBe($originalPassword);
});

test('new visitor created via google has verified email and bypasses email verification', function () {
    expect(User::count())->toBe(0);
    expect(SocialAccount::count())->toBe(0);
    expect(Visitor::count())->toBe(0);

    mockSocialiteUser('google-fresh-user-777', 'brandnew@example.com', 'Brand New Visitor');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    // User created with verified email
    $user = User::where('email', 'brandnew@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->name)->toBe('Brand New Visitor');
    expect($user->hasVerifiedEmail())->toBeTrue();
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
    expect($user->hasRole(RoleName::ADMINISTRATOR->value))->toBeFalse();
    expect($user->hasRole(RoleName::STAFF->value))->toBeFalse();

    // Visitor profile created
    $visitor = Visitor::where('user_id', $user->id)->first();
    expect($visitor)->not->toBeNull();
    expect($visitor->name)->toBe('Brand New Visitor');
    expect($visitor->email)->toBe('brandnew@example.com');
    expect($visitor->phone)->toBe('-');
    expect($visitor->is_active)->toBeTrue();

    // SocialAccount created
    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-fresh-user-777',
    ]);
});

test('repeated google login does not duplicate visitor account records', function () {
    mockSocialiteUser('google-repeat-777', 'repeat@example.com', 'Repeat Visitor');

    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));
    $this->post(route('logout'));

    mockSocialiteUser('google-repeat-777', 'repeat@example.com', 'Repeat Visitor');
    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'repeat@example.com')->sole();
    expect($user->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue()
        ->and(User::where('email', 'repeat@example.com')->count())->toBe(1)
        ->and(Visitor::where('user_id', $user->id)->count())->toBe(1)
        ->and(SocialAccount::where('user_id', $user->id)->where('provider', 'google')->count())->toBe(1);
});

test('missing registered visitor role is logged and leaves no partial google account', function () {
    Role::query()
        ->where('name', RoleName::REGISTERED_VISITOR->value)
        ->where('guard_name', 'web')
        ->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Log::spy();

    mockSocialiteUser('google-missing-role-777', 'missing-role@example.com', 'Missing Role Visitor');

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('error', 'Konfigurasi akun pengunjung belum tersedia. Silakan hubungi administrator.');
    $this->assertDatabaseMissing('users', ['email' => 'missing-role@example.com']);
    $this->assertDatabaseMissing('visitors', ['email' => 'missing-role@example.com']);
    $this->assertDatabaseMissing('social_accounts', ['provider_id' => 'google-missing-role-777']);
    Log::shouldHaveReceived('critical')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'Google OAuth registration failed because required role is missing'
            && $context['role'] === RoleName::REGISTERED_VISITOR->value
            && $context['guard'] === 'web',
    );
});

test('new visitor created via google reaches dashboard without email verification and is redirected to profile edit because profile is incomplete', function () {
    mockSocialiteUser('google-incomplete-888', 'incomplete@example.com', 'Incomplete Visitor');

    $response = $this->get(route('auth.google.callback'));
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'incomplete@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasVerifiedEmail())->toBeTrue();
    expect($user->visitor->isProfileComplete())->toBeFalse();

    // Accessing dashboard does NOT redirect to verification.notice; it directly redirects to profile.edit
    $dashboardResponse = $this->actingAs($user)->get(route('dashboard'));
    $dashboardResponse->assertRedirect(route('profile.edit'));
    $dashboardResponse->assertSessionHas('error', 'Lengkapi data diri Anda terlebih dahulu.');
});

test('existing unverified user linking google account does not silently become verified', function () {
    $user = User::factory()->unverified()->create([
        'name' => 'Unverified User',
        'email' => 'unverified@example.com',
    ]);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    expect($user->hasVerifiedEmail())->toBeFalse();
    expect($user->email_verified_at)->toBeNull();

    mockSocialiteUser('google-unverified-link-1', 'unverified@example.com', 'Unverified User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);

    // Verification status must not change silently
    $refreshedUser = $user->fresh();
    expect($refreshedUser->hasVerifiedEmail())->toBeFalse();
    expect($refreshedUser->email_verified_at)->toBeNull();

    // Still protected by verified middleware
    $this->actingAs($refreshedUser)->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

test('existing verified user linking google account remains verified', function () {
    $verifiedAt = now()->subDays(5);
    $user = User::factory()->create([
        'name' => 'Verified User',
        'email' => 'verified@example.com',
        'email_verified_at' => $verifiedAt,
    ]);
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    mockSocialiteUser('google-verified-link-1', 'verified@example.com', 'Verified User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);

    $refreshedUser = $user->fresh();
    expect($refreshedUser->hasVerifiedEmail())->toBeTrue();
    expect($refreshedUser->email_verified_at->toIso8601String())->toBe($verifiedAt->toIso8601String());
});

test('oauth failure or cancellation is handled gracefully without stack trace', function () {
    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('user')->andThrow(new Exception('OAuth access_denied: user cancelled login'));

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('error', 'Autentikasi dengan Google dibatalkan atau gagal. Silakan coba lagi.');
});

test('oauth callback with empty email or id is rejected safely', function () {
    mockSocialiteUser('', '', 'No ID User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('error', 'Autentikasi dengan Google dibatalkan atau gagal. Silakan coba lagi.');
});

test('google login cannot give privileged roles to new user', function () {
    mockSocialiteUser('google-test-id-100', 'newuser@example.com', 'New Visitor User');

    $this->get(route('auth.google.callback'));

    $user = User::where('email', 'newuser@example.com')->first();
    expect($user->hasRole(RoleName::REGISTERED_VISITOR->value))->toBeTrue();
    expect($user->hasRole(RoleName::ADMINISTRATOR->value))->toBeFalse();
    expect($user->hasRole(RoleName::FRONT_OFFICE->value))->toBeFalse();
    expect($user->hasRole(RoleName::STAFF->value))->toBeFalse();
});

test('registered visitor discard stale janji-temu intended url upon google login', function () {
    $user = User::factory()->create(['email' => 'visitor@example.com']);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-v-1',
    ]);

    // Simulate guest accessing /janji-temu
    $this->withSession(['url.intended' => url('/janji-temu')]);

    mockSocialiteUser('google-v-1', 'visitor@example.com', 'Visitor User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard', absolute: false));
    $response->assertSessionMissing('url.intended');
});

test('operational staff logging in via google preserves intended url', function () {
    $user = User::factory()->create(['email' => 'staff@example.com']);
    $user->assignRole(RoleName::STAFF->value);

    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-staff-1',
    ]);

    $this->withSession(['url.intended' => url('/appointments')]);

    mockSocialiteUser('google-staff-1', 'staff@example.com', 'Staff User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(url('/appointments'));
});

test('front office logging in via google preserves intended url', function () {
    $user = User::factory()->create(['email' => 'fo@example.com']);
    $user->assignRole(RoleName::FRONT_OFFICE->value);

    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-fo-1',
    ]);

    $this->withSession(['url.intended' => url('/visitors')]);

    mockSocialiteUser('google-fo-1', 'fo@example.com', 'Front Office User');

    $response = $this->get(route('auth.google.callback'));

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(url('/visitors'));
});

test('session is regenerated upon successful google login', function () {
    $initialSessionId = session()->getId();

    mockSocialiteUser('google-sess-1', 'sess@example.com', 'Session User');

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect(route('dashboard', absolute: false));
    expect(session()->getId())->not->toBe($initialSessionId);
});

test('non-canonical host on google redirect normalizes to canonical callback origin before initiating oauth', function () {
    config(['services.google.redirect' => 'http://localhost:8000/auth/google/callback']);

    $response = $this->get('http://127.0.0.1:8000/auth/google');

    $response->assertRedirect('http://localhost:8000/auth/google');
    expect(session()->has('state'))->toBeFalse();
});

test('canonical host on google redirect stores oauth state and redirects to google', function () {
    config(['services.google.redirect' => 'http://localhost:8000/auth/google/callback']);

    $response = $this->get('http://localhost:8000/auth/google');

    $response->assertRedirect();
    $location = (string) $response->headers->get('Location');
    expect($location)->toContain('accounts.google.com')
        ->and($location)->toContain('redirect_uri='.urlencode('http://localhost:8000/auth/google/callback'))
        ->and(session()->has('state'))->toBeTrue();
});

test('new google user authenticates on first attempt with active session and normalized email', function () {
    mockSocialiteUser('google-first-attempt-1', 'First.Attempt@Example.COM', 'First Attempt User');

    $callbackResponse = $this->get(route('auth.google.callback'));

    $this->assertAuthenticated();
    $callbackResponse->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'first.attempt@example.com')->first();
    expect($user)->not->toBeNull();

    $dashboardResponse = $this->get(route('dashboard'));
    $dashboardResponse->assertRedirect(route('profile.edit'));

    $profileResponse = $this->get(route('profile.edit'));
    $profileResponse->assertOk();
});

test('oauth failure shares flash error with login inertia page', function () {
    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('user')->andThrow(new Exception('Invalid state'));

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $callbackResponse = $this->get(route('auth.google.callback'));
    $callbackResponse->assertRedirect(route('login'));

    $loginResponse = $this->get(route('login'));
    $loginResponse->assertOk();
    $loginResponse->assertInertia(fn ($page) => $page
        ->component('auth/login')
        ->where('flash.error', 'Autentikasi dengan Google dibatalkan atau gagal. Silakan coba lagi.')
    );
});
