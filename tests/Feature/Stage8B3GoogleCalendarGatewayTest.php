<?php

use App\Enums\GoogleCalendarGatewayStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\GoogleCalendarConnection;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\GoogleCalendar\GoogleCalendarEventId;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarTokenManager;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();
    app(RbacService::class)->syncRolesAndPermissions();

    config()->set('google-calendar', [
        'enabled' => true,
        'client_id' => 'test-client-id',
        'client_secret' => 'test-client-secret',
        'organizer_email' => 'organizer@example.com',
        'calendar_id' => 'target-calendar@example.com',
        'timezone' => 'Asia/Jakarta',
        'location' => 'Ruang Konsultasi',
        'event_id_namespace' => 'testing_ns',
    ]);
});

function createConnectedRecord(array $overrides = []): GoogleCalendarConnection
{
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    return GoogleCalendarConnection::factory()->create(array_merge([
        'singleton_key' => 1,
        'generation' => 1,
        'connected_by' => $admin->id,
        'google_subject' => 'subject-123',
        'google_email' => 'organizer@example.com',
        'calendar_id' => 'target-calendar@example.com',
        'status' => 'connected',
        'access_token' => 'valid-access-token',
        'refresh_token' => 'valid-refresh-token',
        'token_expires_at' => now()->addHour(),
        'scopes' => ['https://www.googleapis.com/auth/calendar.events.owned'],
        'connected_at' => now(),
        'error_code' => null,
    ], $overrides));
}

test('deterministic event ID helper respects Google API format and namespace isolation', function () {
    $uuid1 = (string) Str::uuid();
    $uuid2 = (string) Str::uuid();

    $id1 = GoogleCalendarEventId::generate($uuid1, 'test_ns');
    $id1Repeat = GoogleCalendarEventId::generate($uuid1, 'test_ns');
    $id2 = GoogleCalendarEventId::generate($uuid2, 'test_ns');
    $idDiffNs = GoogleCalendarEventId::generate($uuid1, 'prod_ns');

    expect($id1)->toBe($id1Repeat)
        ->and($id1)->not->toBe($id2)
        ->and($id1)->not->toBe($idDiffNs)
        ->and(GoogleCalendarEventId::isValid($id1))->toBeTrue()
        ->and(GoogleCalendarEventId::isValid($id2))->toBeTrue()
        ->and(GoogleCalendarEventId::isValid($idDiffNs))->toBeTrue();

    // Verify allowed characters [0-9a-v]
    expect(preg_match('/^[0-9a-v]+$/', $id1))->toBe(1)
        ->and(strlen($id1))->toBeGreaterThanOrEqual(5)
        ->and(strlen($id1))->toBeLessThanOrEqual(1024);

    // Validation rejects uppercase, special characters, hyphens, and too short strings
    expect(GoogleCalendarEventId::isValid('ABCDE'))->toBeFalse()
        ->and(GoogleCalendarEventId::isValid('abc-123'))->toBeFalse()
        ->and(GoogleCalendarEventId::isValid('abc'))->toBeFalse()
        ->and(GoogleCalendarEventId::isValid(''))->toBeFalse();
});

test('payload builder strictly follows allowlist and denies sensitive fields', function () {
    $service = Service::factory()->create([
        'name' => 'Konsultasi Perizinan',
        'default_duration_minutes' => 45,
    ]);
    $visitor = Visitor::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'visitor@example.com',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3171012345670001',
    ]);
    $staff = Staff::factory()->create(['name' => 'Petugas Rahasia']);

    $appointment = Appointment::factory()
        ->for($service)
        ->for($visitor)
        ->for($staff)
        ->create([
            'ticket_number' => 'B-TI-01',
            'scheduled_at' => '2026-10-15 10:00:00',
            'calendar_duration_minutes' => 45,
            'calendar_ends_at' => '2026-10-15 10:45:00',
            'calendar_location' => 'Gedung A Lantai 2',
            'calendar_attendee_email' => 'snapshot-email@example.com',
            'calendar_snapshotted_at' => now(),
            'purpose' => 'Pembahasan Rahasia Internal',
            'description' => 'Catatan Tambahan Khusus',
            'rejection_reason' => 'Alasan Rahasia',
            'meeting_result' => 'Hasil Rahasia',
            'feedback_token' => 'secret-feedback-token-12345',
        ]);

    $builder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $builder->build($appointment, 'eventid12345');

    expect($payload['id'])->toBe('eventid12345')
        ->and($payload['summary'])->toBe('Janji Temu — Konsultasi Perizinan')
        ->and($payload['location'])->toBe('Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270')
        ->and($payload['start']['dateTime'])->toBe($appointment->scheduled_at->toIso8601String())
        ->and($payload['start']['timeZone'])->toBe('Asia/Jakarta')
        ->and($payload['end']['dateTime'])->toBe($appointment->calendar_ends_at->toIso8601String())
        ->and($payload['end']['timeZone'])->toBe('Asia/Jakarta')
        ->and($payload['attendees'])->toBe([
            ['email' => $staff->resolveEmail()],
        ])
        ->and($payload['attendees'])->not->toContain(['email' => 'snapshot-email@example.com'])
        ->and($payload['visibility'])->toBe('private')
        ->and($payload['guestsCanInviteOthers'])->toBeFalse()
        ->and($payload['guestsCanModify'])->toBeFalse()
        ->and($payload['guestsCanSeeOtherGuests'])->toBeFalse();

    expect($payload['description'])->toStartWith('Nomor Tiket: B-TI-01')
        ->not->toContain('Kode Pertemuan:')
        ->and($payload['description'])->toContain(route('appointments.show', $appointment->id));

    $appointment->ticket_number = null;
    expect($builder->build($appointment)['description'])->toStartWith('Nomor Tiket: Belum tersedia');

    $source = file_get_contents(app_path('Services/GoogleCalendar/GoogleCalendarEventPayloadBuilder.php'));
    expect($source)->toContain('GC-6.3 temporarily disables visitor invitations by operator decision')
        ->toMatch('/\/\/\s+\$attendees\[\] = \[\'email\' => \$cleanVisitorEmail\];/');

    // Verify strict absence of sensitive fields
    $rawPayloadString = json_encode($payload);
    expect($rawPayloadString)->not->toContain('Petugas Rahasia')
        ->and($rawPayloadString)->not->toContain('3171012345670001')
        ->and($rawPayloadString)->not->toContain('Pembahasan Rahasia Internal')
        ->and($rawPayloadString)->not->toContain('Catatan Tambahan Khusus')
        ->and($rawPayloadString)->not->toContain('Alasan Rahasia')
        ->and($rawPayloadString)->not->toContain('Hasil Rahasia')
        ->and($rawPayloadString)->not->toContain('secret-feedback-token-12345');
});

test('payload builder rejects incomplete snapshots and allows correspondence appointments without director email', function () {
    $service = Service::factory()->create();
    $builder = app(GoogleCalendarEventPayloadBuilder::class);

    // Incomplete snapshot
    $incompleteAppointment = Appointment::factory()->for($service)->create([
        'calendar_snapshotted_at' => null,
    ]);
    expect(fn () => $builder->build($incompleteAppointment))->toThrow(InvalidArgumentException::class);

    // Complete leadership correspondence includes visitor snapshot email even when director_email and PIC are unset
    $correspondenceService = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
    ]);
    $correspondenceAppointment = Appointment::factory()->for($correspondenceService)->create([
        'calendar_duration_minutes' => 30,
        'calendar_ends_at' => now()->addMinutes(30),
        'calendar_location' => 'Ruang Pimpinan',
        'calendar_attendee_email' => 'visitor@example.com',
        'calendar_snapshotted_at' => now(),
    ]);
    $payload = $builder->build($correspondenceAppointment);
    expect($payload['attendees'])->toBe([['email' => 'visitor@example.com']]);
});

test('gateway rejects operations when integration is disabled, unconfigured, or disconnected', function () {
    $gateway = app(GoogleCalendarGateway::class);

    // 1. Integration disabled
    config()->set('google-calendar.enabled', false);
    $resultDisabled = $gateway->getEvent('event123');
    expect($resultDisabled->status)->toBe(GoogleCalendarGatewayStatus::PermanentFailure)
        ->and($resultDisabled->errorCode)->toBe('integration_disabled');

    config()->set('google-calendar.enabled', true);

    // 2. Configuration incomplete
    config()->set('google-calendar.client_secret', null);
    $resultUnconfigured = $gateway->getEvent('event123');
    expect($resultUnconfigured->status)->toBe(GoogleCalendarGatewayStatus::PermanentFailure)
        ->and($resultUnconfigured->errorCode)->toBe('configuration_incomplete');

    config()->set('google-calendar.client_secret', 'test-client-secret');

    // 3. Not connected
    $resultNotConnected = $gateway->getEvent('event123');
    expect($resultNotConnected->status)->toBe(GoogleCalendarGatewayStatus::ReconnectRequired)
        ->and($resultNotConnected->errorCode)->toBe('not_connected');

    // 4. Status is reconnect_required
    createConnectedRecord(['status' => 'reconnect_required', 'error_code' => 'invalid_grant']);
    $resultReconnect = $gateway->getEvent('event123');
    expect($resultReconnect->status)->toBe(GoogleCalendarGatewayStatus::ReconnectRequired);

    // 5. Organizer mismatch
    GoogleCalendarConnection::query()->update([
        'status' => 'connected',
        'google_email' => 'other-organizer@example.com',
    ]);
    $resultMismatch = $gateway->getEvent('event123');
    expect($resultMismatch->status)->toBe(GoogleCalendarGatewayStatus::PermanentFailure)
        ->and($resultMismatch->errorCode)->toBe('organizer_mismatch');

    Http::assertNothingSent();
});

test('token manager uses valid token without calling refresh when outside buffer', function () {
    createConnectedRecord([
        'access_token' => 'active-cached-token',
        'token_expires_at' => now()->addMinutes(30),
    ]);

    $calendarUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123';
    Http::fake([
        $calendarUrl => Http::response(['id' => 'event123', 'status' => 'confirmed'], 200),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->isSuccess())->toBeTrue()
        ->and($result->data['id'])->toBe('event123');

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer active-cached-token'));
    Http::assertNotSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token');
});

test('token manager refreshes token when expired or near expiry and preserves refresh token when omitted by Google', function () {
    $connection = createConnectedRecord([
        'access_token' => 'stale-token',
        'refresh_token' => 'original-refresh-token',
        'token_expires_at' => now()->addSeconds(100), // within 300s buffer
    ]);

    $calendarUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123';
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'new-refreshed-token',
            'expires_in' => 3600,
        ], 200),
        $calendarUrl => Http::response(['id' => 'event123', 'status' => 'confirmed'], 200),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->isSuccess())->toBeTrue();
    $connection->refresh();
    expect($connection->access_token)->toBe('new-refreshed-token')
        ->and($connection->refresh_token)->toBe('original-refresh-token')
        ->and($connection->token_expires_at->isAfter(now()->addMinutes(50)))->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request['refresh_token'] === 'original-refresh-token');
    Http::assertSent(fn ($request) => $request->url() === $calendarUrl
        && $request->hasHeader('Authorization', 'Bearer new-refreshed-token'));
});

test('token manager updates refresh token when Google returns a new one', function () {
    $connection = createConnectedRecord([
        'token_expires_at' => now()->subMinute(),
        'refresh_token' => 'old-refresh-token',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'brand-new-access-token',
            'refresh_token' => 'brand-new-refresh-token',
            'expires_in' => 3600,
        ], 200),
    ]);

    $tokenManager = app(GoogleCalendarTokenManager::class);
    $res = $tokenManager->getAccessToken();

    expect($res['token'])->toBe('brand-new-access-token')
        ->and($res['error'])->toBeNull();

    $connection->refresh();
    expect($connection->access_token)->toBe('brand-new-access-token')
        ->and($connection->refresh_token)->toBe('brand-new-refresh-token');
});

test('invalid_grant marks connection reconnect_required and halts operations without affecting appointments', function () {
    $connection = createConnectedRecord([
        'token_expires_at' => now()->subMinute(),
    ]);

    $appointment = Appointment::factory()->create(['status' => 'Approved']);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'Token has been expired or revoked.',
        ], 400),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->status)->toBe(GoogleCalendarGatewayStatus::ReconnectRequired)
        ->and($result->errorCode)->toBe('invalid_grant');

    $connection->refresh();
    expect($connection->status)->toBe('reconnect_required')
        ->and($connection->error_code)->toBe('invalid_grant')
        ->and($connection->access_token)->toBeNull();

    // Appointment status must remain untouched
    expect($appointment->fresh()->status)->toBe('Approved');
});

test('concurrent refresh handles locking safely and does not repeat token requests', function () {
    createConnectedRecord([
        'access_token' => 'expiring-token',
        'token_expires_at' => now()->subMinute(),
    ]);

    $callCount = 0;
    Http::fake([
        'https://oauth2.googleapis.com/token' => function () use (&$callCount) {
            $callCount++;

            return Http::response([
                'access_token' => 'refreshed-token-'.$callCount,
                'expires_in' => 3600,
            ], 200);
        },
    ]);

    $tokenManager = app(GoogleCalendarTokenManager::class);

    // Call getAccessToken multiple times
    $res1 = $tokenManager->getAccessToken();
    $res2 = $tokenManager->getAccessToken();

    expect($res1['token'])->toBe('refreshed-token-1')
        ->and($res2['token'])->toBe('refreshed-token-1')
        ->and($callCount)->toBe(1);
});

test('disconnect during in-flight refresh does not reactivate connection or restore credentials', function () {
    $connection = createConnectedRecord([
        'generation' => 1,
        'token_expires_at' => now()->subMinute(),
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => function () use ($connection) {
            // Simulate disconnect happening while HTTP request is flying
            $connection->update([
                'generation' => 2,
                'status' => 'disconnected',
                'access_token' => null,
                'refresh_token' => null,
                'disconnected_at' => now(),
            ]);

            return Http::response([
                'access_token' => 'stale-token-during-disconnect',
                'expires_in' => 3600,
            ], 200);
        },
    ]);

    $tokenManager = app(GoogleCalendarTokenManager::class);
    $res = $tokenManager->getAccessToken();

    expect($res['token'])->toBeNull()
        ->and($res['error']->status)->toBe(GoogleCalendarGatewayStatus::ReconnectRequired);

    $connection->refresh();
    expect($connection->status)->toBe('disconnected')
        ->and($connection->access_token)->toBeNull()
        ->and($connection->refresh_token)->toBeNull();
});

test('single retry after HTTP 401 recovers with token refresh', function () {
    createConnectedRecord([
        'access_token' => 'initial-token',
        'token_expires_at' => now()->addHour(),
    ]);

    $calendarUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123';
    $attempts = 0;

    Http::fake([
        $calendarUrl => function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                return Http::response(['error' => ['message' => 'Invalid Credentials', 'code' => 401]], 401);
            }

            return Http::response(['id' => 'event123', 'status' => 'confirmed'], 200);
        },
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'recovered-access-token',
            'expires_in' => 3600,
        ], 200),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->isSuccess())->toBeTrue()
        ->and($attempts)->toBe(2);

    Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token');
});

test('persistent 401 after retry marks reconnect_required', function () {
    $connection = createConnectedRecord([
        'access_token' => 'initial-token',
        'token_expires_at' => now()->addHour(),
    ]);

    $calendarUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123';

    Http::fake([
        $calendarUrl => Http::response(['error' => ['message' => 'Invalid Credentials', 'code' => 401]], 401),
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'recovered-access-token',
            'expires_in' => 3600,
        ], 200),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->status)->toBe(GoogleCalendarGatewayStatus::ReconnectRequired)
        ->and($result->errorCode)->toBe('unauthorized');

    $connection->refresh();
    expect($connection->status)->toBe('reconnect_required');
});

test('create event sends explicit ID and sendUpdates query and classifies 409 conflict', function () {
    createConnectedRecord();

    $eventsUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events?sendUpdates=all';

    Http::fake([
        $eventsUrl => Http::response(['error' => ['message' => 'Event already exists', 'code' => 409]], 409),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->createEvent('event123', ['summary' => 'Test Event']);

    expect($result->status)->toBe(GoogleCalendarGatewayStatus::Conflict)
        ->and($result->errorCode)->toBe('event_conflict')
        ->and($result->httpStatus)->toBe(409);

    Http::assertSent(fn ($request) => $request->url() === $eventsUrl
        && $request['id'] === 'event123'
        && $request['summary'] === 'Test Event');
});

test('mutation timeout returns unknown mutation without blind retry', function () {
    createConnectedRecord();

    $eventsUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events?sendUpdates=all';
    $attempts = 0;

    Http::fake([
        $eventsUrl => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('cURL error 28: Operation timed out after 10000 milliseconds');
        },
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->createEvent('event123', ['summary' => 'Test Event']);

    expect($result->status)->toBe(GoogleCalendarGatewayStatus::UnknownMutation)
        ->and($result->errorCode)->toBe('mutation_timeout_unknown')
        ->and($attempts)->toBe(1);
});

test('read timeout on get event returns transient failure', function () {
    createConnectedRecord();

    $eventUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123';
    $attempts = 0;

    Http::fake([
        $eventUrl => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('cURL error 28: Connection timed out');
        },
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->status)->toBe(GoogleCalendarGatewayStatus::TransientFailure)
        ->and($result->errorCode)->toBe('network_timeout')
        ->and($attempts)->toBe(1);
});

test('patch event includes If-Match header when etag is provided and classifies 412 conflict', function () {
    createConnectedRecord();

    $patchUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123?sendUpdates=all';

    Http::fake([
        $patchUrl => Http::response(['error' => ['message' => 'Precondition Failed', 'code' => 412]], 412),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->patchEvent('event123', ['summary' => 'Updated'], etag: '"etag-version-1"');

    expect($result->status)->toBe(GoogleCalendarGatewayStatus::Conflict)
        ->and($result->errorCode)->toBe('precondition_failed')
        ->and($result->httpStatus)->toBe(412);

    Http::assertSent(fn ($request) => $request->url() === $patchUrl
        && $request->hasHeader('If-Match', '"etag-version-1"'));
});

test('delete event is idempotent and treats 404 or 410 as success', function (int $status) {
    createConnectedRecord();

    $deleteUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123?sendUpdates=all';

    Http::fake([
        $deleteUrl => Http::response(['error' => ['message' => 'Resource gone', 'code' => $status]], $status),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->deleteEvent('event123');

    expect($result->isSuccess())->toBeTrue()
        ->and($result->data['idempotent_deleted'])->toBeTrue()
        ->and($result->data['status'])->toBe('cancelled');
})->with([404, 410]);

test('error classification handles all required HTTP status codes and reasons', function (int $status, ?array $responseBody, GoogleCalendarGatewayStatus $expectedStatus, string $expectedCode) {
    createConnectedRecord();

    $eventUrl = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode('target-calendar@example.com').'/events/event123';

    Http::fake([
        $eventUrl => Http::response($responseBody ?? [], $status),
    ]);

    $gateway = app(GoogleCalendarGateway::class);
    $result = $gateway->getEvent('event123');

    expect($result->status)->toBe($expectedStatus)
        ->and($result->errorCode)->toBe($expectedCode);
})->with([
    [404, ['error' => ['message' => 'Not Found']], GoogleCalendarGatewayStatus::NotFound, 'event_not_found'],
    [409, ['error' => ['message' => 'Conflict']], GoogleCalendarGatewayStatus::Conflict, 'event_conflict'],
    [412, ['error' => ['message' => 'Precondition Failed']], GoogleCalendarGatewayStatus::Conflict, 'precondition_failed'],
    [429, ['error' => ['message' => 'Too Many Requests']], GoogleCalendarGatewayStatus::TransientFailure, 'rate_limit_exceeded'],
    [500, ['error' => ['message' => 'Server Error']], GoogleCalendarGatewayStatus::TransientFailure, 'google_server_error'],
    [503, ['error' => ['message' => 'Service Unavailable']], GoogleCalendarGatewayStatus::TransientFailure, 'google_server_error'],
    [403, ['error' => ['errors' => [['reason' => 'rateLimitExceeded']]]], GoogleCalendarGatewayStatus::TransientFailure, 'quota_exceeded'],
    [403, ['error' => ['errors' => [['reason' => 'userRateLimitExceeded']]]], GoogleCalendarGatewayStatus::TransientFailure, 'quota_exceeded'],
    [403, ['error' => ['errors' => [['reason' => 'insufficientPermissions']]]], GoogleCalendarGatewayStatus::PermanentFailure, 'insufficient_permissions'],
    [403, ['error' => ['errors' => [['reason' => 'forbiddenOther']]]], GoogleCalendarGatewayStatus::PermanentFailure, 'forbidden'],
    [400, ['error' => ['message' => 'Bad Request']], GoogleCalendarGatewayStatus::PermanentFailure, 'bad_request'],
]);
