<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole(RoleName::ADMINISTRATOR);
    config()->set('google-calendar', [
        'enabled' => true, 'client_id' => 'calendar-client', 'client_secret' => 'calendar-secret',
        'organizer_email' => 'organizer@example.com', 'calendar_id' => 'target@example.com', 'timezone' => 'Asia/Jakarta',
    ]);
});

function oauthSession(User $user, string $state): array
{
    return ['google_calendar_oauth_state' => [
        'value' => hash('sha256', $state), 'user_id' => $user->id, 'expires_at' => now()->addMinute()->timestamp,
    ]];
}

function fakeGoogle(string $subject = 'subject-1', string $email = 'organizer@example.com', ?string $refreshToken = 'refresh-secret', string $scope = 'openid email https://www.googleapis.com/auth/calendar.events.owned', int $calendarStatus = 200): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(array_filter([
            'access_token' => 'access-secret', 'refresh_token' => $refreshToken, 'expires_in' => 3600, 'scope' => $scope,
        ], fn ($value) => $value !== null)),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => $subject, 'email' => $email]),
        'https://www.googleapis.com/calendar/v3/calendars/*' => Http::response([], $calendarStatus),
    ]);
}

test('non administrator roles cannot access any calendar endpoint', function (RoleName $role) {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($role);

    foreach (['google-calendar.edit', 'google-calendar.redirect', 'google-calendar.callback'] as $route) {
        $this->actingAs($user)->get(route($route))->assertForbidden();
    }
    $this->actingAs($user)->delete(route('google-calendar.destroy'))->assertForbidden();
})->with([
    RoleName::FRONT_OFFICE,
    RoleName::STAFF,
    RoleName::REGISTERED_VISITOR,
    RoleName::LEADERSHIP_SECRETARY,
]);

test('administrator can access calendar settings', function () {
    $this->actingAs($this->user)->get(route('google-calendar.edit'))->assertOk();
});

test('permission seeder grants calendar management only to administrator', function () {
    foreach (RoleName::cases() as $role) {
        expect(Role::findByName($role->value)->hasPermissionTo(PermissionName::GoogleCalendarManage))
            ->toBe($role === RoleName::ADMINISTRATOR);
    }
});

test('page exposes explicit disabled unconfigured and connection props without secrets', function () {
    config()->set('google-calendar.enabled', false);
    config()->set('google-calendar.calendar_id', null);
    GoogleCalendarConnection::factory()->create(['connected_by' => $this->user]);

    $this->actingAs($this->user)->get(route('google-calendar.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/google-calendar')->where('enabled', false)->where('configured', false)
        ->where('connection.status', 'connected')->missing('connection.access_token')->missing('connection.refresh_token')->missing('connection.google_subject'));
});

test('incomplete or disabled configuration never starts oauth', function () {
    config()->set('google-calendar.client_secret', null);
    Http::fake();
    $this->actingAs($this->user)->get(route('google-calendar.redirect'))->assertSessionHas('error');
    Http::assertNothingSent();
});

test('redirect stores bounded user state and requests consent offline exact scope', function () {
    $response = $this->actingAs($this->user)->get(route('google-calendar.redirect'));
    $response->assertRedirect();
    expect($response->getStatusCode())->toBe(302);
    expect($response->headers->get('Location'))->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?');
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query)->toMatchArray(['access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true'])
        ->and(explode(' ', $query['scope']))->toContain('https://www.googleapis.com/auth/calendar.events.owned')
        ->and(session('google_calendar_oauth_state.user_id'))->toBe($this->user->id);
});

test('callback verifies scope identity and target access then stores encrypted fields', function () {
    fakeGoogle();
    $state = Str::random(64);
    $this->actingAs($this->user)->withSession(oauthSession($this->user, $state))
        ->get(route('google-calendar.callback', ['state' => $state, 'code' => 'code']))->assertSessionHas('success');

    $connection = GoogleCalendarConnection::firstOrFail();
    expect($connection->google_subject)->toBe('subject-1')->and($connection->calendar_id)->toBe('target@example.com')
        ->and($connection->status)->toBe('connected')->and($connection->connected_at)->not->toBeNull()
        ->and(Crypt::decryptString($connection->getRawOriginal('access_token')))->toBe('access-secret')
        ->and($connection->getRawOriginal('access_token'))->not->toContain('access-secret');
    Http::assertSent(fn ($request) => str_contains($request->url(), rawurlencode('target@example.com')) && $request['maxResults'] === 1);
});

test('callback rejects replay wrong session user expired state and consent denial without google calls', function (string $variant) {
    Http::fake();
    $state = Str::random(64);
    $session = oauthSession($this->user, $state);
    if ($variant === 'wrong user') {
        $session['google_calendar_oauth_state']['user_id']++;
    }
    if ($variant === 'expired') {
        $session['google_calendar_oauth_state']['expires_at'] = now()->subSecond()->timestamp;
    }
    $query = ['state' => $variant === 'wrong state' ? 'wrong' : $state, $variant === 'consent' ? 'error' : 'code' => 'denied'];

    $this->actingAs($this->user)->withSession($session)->get(route('google-calendar.callback', $query))->assertSessionHas('error');
    $this->get(route('google-calendar.callback', ['state' => $state, 'code' => 'again']))->assertSessionHas('error');
    Http::assertNothingSent();
})->with(['wrong state', 'wrong user', 'expired', 'consent']);

test('scope organizer and calendar failures are rejected', function (string $case) {
    match ($case) {
        'scope' => fakeGoogle(scope: 'openid email'),
        'organizer' => fakeGoogle(email: 'other@example.com'),
        'calendar' => fakeGoogle(calendarStatus: 403),
    };
    $state = Str::random(64);
    $this->actingAs($this->user)->withSession(oauthSession($this->user, $state))
        ->get(route('google-calendar.callback', ['state' => $state, 'code' => 'secret-code']))->assertSessionHas('error');
    expect(GoogleCalendarConnection::count())->toBe(0);
})->with(['scope', 'organizer', 'calendar']);

test('missing refresh token is retained only for same subject and calendar', function () {
    $connection = GoogleCalendarConnection::factory()->create([
        'connected_by' => $this->user, 'google_subject' => 'subject-1', 'calendar_id' => 'target@example.com', 'refresh_token' => 'old-refresh',
    ]);
    fakeGoogle(refreshToken: null);
    $state = Str::random(64);
    $this->actingAs($this->user)->withSession(oauthSession($this->user, $state))->get(route('google-calendar.callback', ['state' => $state, 'code' => 'code']))->assertSessionHas('success');
    expect($connection->fresh()->refresh_token)->toBe('old-refresh');
});

test('different account cannot inherit existing refresh token', function () {
    $connection = GoogleCalendarConnection::factory()->create([
        'connected_by' => $this->user, 'google_subject' => 'subject-1', 'calendar_id' => 'target@example.com', 'refresh_token' => 'old-refresh',
    ]);
    fakeGoogle(subject: 'subject-2', refreshToken: null);
    $state = Str::random(64);
    $this->actingAs($this->user)->withSession(oauthSession($this->user, $state))->get(route('google-calendar.callback', ['state' => $state, 'code' => 'code']))->assertSessionHas('error');
    expect($connection->fresh()->google_subject)->toBe('subject-1')->and($connection->fresh()->refresh_token)->toBe('old-refresh');
});

test('disconnect deletes local secrets immediately even when revocation fails', function () {
    $connection = GoogleCalendarConnection::factory()->create(['connected_by' => $this->user]);
    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response([], 500)]);
    $this->actingAs($this->user)->delete(route('google-calendar.destroy'))->assertSessionHas('error');
    $connection->refresh();
    expect($connection->status)->toBe('disconnected')->and($connection->access_token)->toBeNull()
        ->and($connection->refresh_token)->toBeNull()->and($connection->disconnected_at)->not->toBeNull();
});

test('database enforces singleton during concurrent-style insert', function () {
    GoogleCalendarConnection::factory()->create(['connected_by' => $this->user]);
    expect(fn () => GoogleCalendarConnection::factory()->create(['connected_by' => $this->user]))->toThrow(QueryException::class);
});
