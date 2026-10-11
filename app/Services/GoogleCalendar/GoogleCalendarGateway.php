<?php

namespace App\Services\GoogleCalendar;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleCalendarGateway
{
    public function __construct(
        protected GoogleCalendarTokenManager $tokenManager,
    ) {}

    /**
     * Retrieve an existing event by ID from the configured Google Calendar.
     */
    public function getEvent(string $eventId): GoogleCalendarGatewayResult
    {
        $url = $this->buildEventUrl($eventId);

        return $this->execute(
            method: 'GET',
            url: $url,
            isMutation: false,
            eventId: $eventId,
        );
    }

    /**
     * Create a new event with an explicit ID in the configured Google Calendar.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createEvent(string $eventId, array $payload): GoogleCalendarGatewayResult
    {
        $payload['id'] = $eventId;
        $url = $this->buildBaseUrl().'?sendUpdates=all';

        return $this->execute(
            method: 'POST',
            url: $url,
            payload: $payload,
            isMutation: true,
            eventId: $eventId,
        );
    }

    /**
     * Patch an existing event in the configured Google Calendar.
     *
     * @param  array<string, mixed>  $payload
     */
    public function patchEvent(string $eventId, array $payload, ?string $etag = null): GoogleCalendarGatewayResult
    {
        $url = $this->buildEventUrl($eventId).'?sendUpdates=all';
        $headers = [];

        if (is_string($etag) && $etag !== '') {
            $headers['If-Match'] = $etag;
        }

        return $this->execute(
            method: 'PATCH',
            url: $url,
            payload: $payload,
            headers: $headers,
            isMutation: true,
            eventId: $eventId,
        );
    }

    /**
     * Delete an event by ID from the configured Google Calendar (idempotent).
     */
    public function deleteEvent(string $eventId): GoogleCalendarGatewayResult
    {
        $url = $this->buildEventUrl($eventId).'?sendUpdates=all';

        return $this->execute(
            method: 'DELETE',
            url: $url,
            isMutation: true,
            eventId: $eventId,
        );
    }

    /**
     * Execute the HTTP request with single 401 retry and structured error mapping.
     *
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, string>  $headers
     */
    protected function execute(
        string $method,
        string $url,
        ?array $payload = null,
        array $headers = [],
        bool $isMutation = false,
        ?string $eventId = null,
    ): GoogleCalendarGatewayResult {
        $tokenResult = $this->tokenManager->getAccessToken();

        if ($tokenResult['token'] === null) {
            return $tokenResult['error'] ?? GoogleCalendarGatewayResult::reconnectRequired('token_unavailable');
        }

        $accessToken = $tokenResult['token'];
        $attempt = 1;

        while ($attempt <= 2) {
            try {
                $client = Http::withToken($accessToken)
                    ->withHeaders($headers)
                    ->connectTimeout(5)
                    ->timeout(10)
                    ->acceptJson();

                $response = match (strtoupper($method)) {
                    'GET' => $client->get($url),
                    'POST' => $client->post($url, $payload ?? []),
                    'PATCH' => $client->patch($url, $payload ?? []),
                    'DELETE' => $client->delete($url),
                    default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
                };
            } catch (ConnectionException $exception) {
                Log::warning('Google Calendar request timed out', [
                    'method' => $method,
                    'event_id' => $eventId,
                    'exception' => $exception::class,
                ]);

                if ($isMutation) {
                    return GoogleCalendarGatewayResult::unknownMutation('mutation_timeout_unknown');
                }

                return GoogleCalendarGatewayResult::transientFailure('network_timeout', 'Koneksi ke Google Calendar waktu habis.');
            } catch (Throwable $exception) {
                Log::warning('Google Calendar network exception occurred', [
                    'method' => $method,
                    'event_id' => $eventId,
                    'exception' => $exception::class,
                ]);

                if ($isMutation) {
                    return GoogleCalendarGatewayResult::unknownMutation('mutation_error_unknown');
                }

                return GoogleCalendarGatewayResult::transientFailure('request_exception', 'Terjadi gangguan koneksi ke Google Calendar.');
            }

            if ($response->status() === 401) {
                if ($attempt === 1) {
                    $refreshResult = $this->tokenManager->getAccessToken(forceRefresh: true);
                    if ($refreshResult['token'] !== null) {
                        $accessToken = $refreshResult['token'];
                        $attempt++;

                        continue;
                    }

                    return $refreshResult['error'] ?? GoogleCalendarGatewayResult::reconnectRequired('token_refresh_failed');
                }

                $this->tokenManager->markReconnectRequired('unauthorized_after_refresh');

                return GoogleCalendarGatewayResult::reconnectRequired('unauthorized', 'Akses Google Calendar ditolak (401) setelah pembaruan token.');
            }

            return $this->classifyResponse($response, $method, $eventId);
        }

        return GoogleCalendarGatewayResult::permanentFailure('exhausted_attempts', 'Percobaan permintaan ke Google Calendar telah habis.');
    }

    /**
     * Classify Google Calendar API HTTP response into structured domain result.
     */
    protected function classifyResponse(Response $response, string $method, ?string $eventId): GoogleCalendarGatewayResult
    {
        $status = $response->status();

        if (in_array($status, [200, 201, 204], true)) {
            $json = $response->json();
            $data = is_array($json) ? [
                'id' => $json['id'] ?? $eventId,
                'status' => $json['status'] ?? null,
                'html_link' => $json['htmlLink'] ?? null,
                'etag' => $json['etag'] ?? null,
                'updated' => $json['updated'] ?? null,
            ] : ($eventId ? ['id' => $eventId] : null);

            return GoogleCalendarGatewayResult::success($data, $status);
        }

        if (in_array($status, [404, 410], true)) {
            if (strtoupper($method) === 'DELETE') {
                return GoogleCalendarGatewayResult::success(
                    data: ['id' => $eventId, 'status' => 'cancelled', 'idempotent_deleted' => true],
                    httpStatus: $status,
                    message: 'Event sudah tidak ada di Google Calendar (idempotent delete).',
                );
            }

            return GoogleCalendarGatewayResult::notFound('event_not_found', 'Event tidak ditemukan pada Google Calendar.', $status);
        }

        if ($status === 409) {
            return GoogleCalendarGatewayResult::conflict('event_conflict', 'Konflik ID event atau status pada Google Calendar.', 409);
        }

        if ($status === 412) {
            return GoogleCalendarGatewayResult::conflict('precondition_failed', 'Prekondisi ETag tidak sesuai (412 Precondition Failed).', 412);
        }

        if ($status === 429) {
            return GoogleCalendarGatewayResult::transientFailure('rate_limit_exceeded', 'Batas kuota kecepatan (rate limit) Google Calendar tercapai.', 429);
        }

        if (in_array($status, [500, 502, 503, 504], true)) {
            return GoogleCalendarGatewayResult::transientFailure('google_server_error', 'Layanan Google Calendar mengalami gangguan sementara.', $status);
        }

        if ($status === 403) {
            $errors = $response->json('error.errors');
            $reason = is_array($errors) && isset($errors[0]['reason']) ? (string) $errors[0]['reason'] : '';

            if (in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded', 'dailyLimitExceeded'], true)) {
                return GoogleCalendarGatewayResult::transientFailure('quota_exceeded', 'Batas kuota Google Calendar terlampaui.', 403);
            }

            if (in_array($reason, ['insufficientPermissions', 'accessNotConfigured', 'unauthorizedClient'], true)) {
                return GoogleCalendarGatewayResult::permanentFailure('insufficient_permissions', 'Izin akses Google Calendar tidak mencukupi.', 403);
            }

            return GoogleCalendarGatewayResult::permanentFailure('forbidden', 'Akses Google Calendar ditolak (403).', 403);
        }

        if ($status === 400) {
            return GoogleCalendarGatewayResult::permanentFailure('bad_request', 'Permintaan data ke Google Calendar tidak valid.', 400);
        }

        if ($response->clientError()) {
            return GoogleCalendarGatewayResult::permanentFailure('client_error', "Permintaan ditolak Google Calendar (HTTP {$status}).", $status);
        }

        return GoogleCalendarGatewayResult::transientFailure('unknown_response', "Respons tidak terduga dari Google Calendar (HTTP {$status}).", $status);
    }

    private function buildBaseUrl(): string
    {
        $calendarId = rawurlencode((string) config('google-calendar.calendar_id'));

        return "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events";
    }

    private function buildEventUrl(string $eventId): string
    {
        $encodedEventId = rawurlencode($eventId);

        return $this->buildBaseUrl()."/{$encodedEventId}";
    }
}
