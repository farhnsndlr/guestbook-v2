<?php

namespace App\Services\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleCalendarTokenManager
{
    /**
     * Documented safety buffer before token expiration (5 minutes).
     */
    public const EXPIRY_BUFFER_SECONDS = 300;

    /**
     * Lock timeout for serialized refresh operations (15 seconds).
     */
    public const LOCK_TIMEOUT_SECONDS = 15;

    /**
     * Resolve a valid access token or return a structured gateway failure.
     *
     * @return array{token: ?string, error: ?GoogleCalendarGatewayResult}
     */
    public function getAccessToken(bool $forceRefresh = false): array
    {
        if (! config('google-calendar.enabled')) {
            return [
                'token' => null,
                'error' => GoogleCalendarGatewayResult::permanentFailure('integration_disabled', 'Integrasi Google Calendar dinonaktifkan.'),
            ];
        }

        if (! $this->isConfigured()) {
            return [
                'token' => null,
                'error' => GoogleCalendarGatewayResult::permanentFailure('configuration_incomplete', 'Konfigurasi Google Calendar belum lengkap.'),
            ];
        }

        $connection = GoogleCalendarConnection::query()->where('singleton_key', 1)->first();

        if (! $connection || $connection->status !== 'connected') {
            return [
                'token' => null,
                'error' => GoogleCalendarGatewayResult::reconnectRequired('not_connected', 'Google Calendar belum terhubung atau memerlukan otorisasi ulang.'),
            ];
        }

        if (strcasecmp((string) $connection->google_email, (string) config('google-calendar.organizer_email')) !== 0) {
            return [
                'token' => null,
                'error' => GoogleCalendarGatewayResult::permanentFailure('organizer_mismatch', 'Akun Google Calendar tidak sesuai dengan organizer yang dikonfigurasi.'),
            ];
        }

        if ($connection->calendar_id !== config('google-calendar.calendar_id')) {
            return [
                'token' => null,
                'error' => GoogleCalendarGatewayResult::permanentFailure('calendar_mismatch', 'Calendar ID tidak sesuai dengan konfigurasi yang aktif.'),
            ];
        }

        if (! $forceRefresh && is_string($connection->access_token) && $connection->access_token !== '' && $this->isTokenFresh($connection)) {
            return [
                'token' => $connection->access_token,
                'error' => null,
            ];
        }

        return $this->serializedRefresh($forceRefresh);
    }

    /**
     * Mark the connection as requiring reconnect due to invalidation or permanent auth error.
     */
    public function markReconnectRequired(string $errorCode = 'reconnect_required'): void
    {
        GoogleCalendarConnection::query()
            ->where('singleton_key', 1)
            ->where('status', 'connected')
            ->update([
                'status' => 'reconnect_required',
                'error_code' => $errorCode,
                'access_token' => null,
                'token_expires_at' => null,
            ]);

        Log::warning('Google Calendar connection marked as reconnect_required', ['error_code' => $errorCode]);
    }

    /**
     * Serialized refresh with distributed lock and generation check.
     *
     * @return array{token: ?string, error: ?GoogleCalendarGatewayResult}
     */
    private function serializedRefresh(bool $forceRefresh): array
    {
        $lock = Cache::lock('google_calendar_token_refresh', self::LOCK_TIMEOUT_SECONDS);

        try {
            return $lock->block(5, function () use ($forceRefresh): array {
                $connection = GoogleCalendarConnection::query()->where('singleton_key', 1)->first();

                if (! $connection || $connection->status !== 'connected') {
                    return [
                        'token' => null,
                        'error' => GoogleCalendarGatewayResult::reconnectRequired('not_connected', 'Google Calendar tidak aktif.'),
                    ];
                }

                if (! $forceRefresh && is_string($connection->access_token) && $connection->access_token !== '' && $this->isTokenFresh($connection)) {
                    return [
                        'token' => $connection->access_token,
                        'error' => null,
                    ];
                }

                $refreshToken = $connection->refresh_token;
                if (! is_string($refreshToken) || $refreshToken === '') {
                    $this->markReconnectRequired('missing_refresh_token');

                    return [
                        'token' => null,
                        'error' => GoogleCalendarGatewayResult::reconnectRequired('missing_refresh_token', 'Refresh token tidak ditemukan.'),
                    ];
                }

                $generation = $connection->generation;

                try {
                    $response = Http::asForm()
                        ->connectTimeout(5)
                        ->timeout(10)
                        ->post('https://oauth2.googleapis.com/token', [
                            'client_id' => config('google-calendar.client_id'),
                            'client_secret' => config('google-calendar.client_secret'),
                            'refresh_token' => $refreshToken,
                            'grant_type' => 'refresh_token',
                        ]);
                } catch (Throwable $exception) {
                    Log::warning('Google Calendar token refresh request failed', [
                        'exception' => $exception::class,
                    ]);

                    return [
                        'token' => null,
                        'error' => GoogleCalendarGatewayResult::transientFailure('refresh_network_timeout', 'Waktu habis saat menghubungi OAuth Google.'),
                    ];
                }

                if ($response->failed()) {
                    $body = $response->json();
                    $error = is_array($body) ? ($body['error'] ?? null) : null;

                    if ($error === 'invalid_grant' || in_array($response->status(), [400, 401], true)) {
                        $this->markReconnectRequired('invalid_grant');

                        return [
                            'token' => null,
                            'error' => GoogleCalendarGatewayResult::reconnectRequired('invalid_grant', 'Akses Google Calendar telah dicabut atau kedaluwarsa.'),
                        ];
                    }

                    return [
                        'token' => null,
                        'error' => GoogleCalendarGatewayResult::transientFailure('refresh_failed', 'Gagal memperbarui token Google Calendar.'),
                    ];
                }

                $newAccessToken = $response->json('access_token');
                $expiresIn = (int) $response->json('expires_in', 3600);
                $returnedRefreshToken = $response->json('refresh_token');

                if (! is_string($newAccessToken) || $newAccessToken === '') {
                    return [
                        'token' => null,
                        'error' => GoogleCalendarGatewayResult::permanentFailure('invalid_token_response', 'Respons token dari Google tidak valid.'),
                    ];
                }

                $updateValues = [
                    'access_token' => Crypt::encryptString($newAccessToken),
                    'token_expires_at' => now()->addSeconds($expiresIn),
                    'error_code' => null,
                ];

                if (is_string($returnedRefreshToken) && $returnedRefreshToken !== '') {
                    $updateValues['refresh_token'] = Crypt::encryptString($returnedRefreshToken);
                }

                $affected = GoogleCalendarConnection::query()
                    ->where('singleton_key', 1)
                    ->where('generation', $generation)
                    ->where('status', 'connected')
                    ->update($updateValues);

                if ($affected === 0) {
                    Log::warning('Google Calendar token refresh skipped: connection state changed during request');

                    return [
                        'token' => null,
                        'error' => GoogleCalendarGatewayResult::reconnectRequired('connection_state_changed', 'Status koneksi berubah selama proses refresh.'),
                    ];
                }

                return [
                    'token' => $newAccessToken,
                    'error' => null,
                ];
            });
        } catch (Throwable $exception) {
            Log::warning('Google Calendar token refresh lock failure', ['exception' => $exception::class]);

            return [
                'token' => null,
                'error' => GoogleCalendarGatewayResult::transientFailure('refresh_lock_timeout', 'Gagal memperoleh kunci antrean refresh token.'),
            ];
        }
    }

    private function isTokenFresh(GoogleCalendarConnection $connection): bool
    {
        if ($connection->token_expires_at === null) {
            return false;
        }

        return $connection->token_expires_at->isAfter(now()->addSeconds(self::EXPIRY_BUFFER_SECONDS));
    }

    private function isConfigured(): bool
    {
        return collect(['client_id', 'client_secret', 'organizer_email', 'calendar_id', 'timezone'])
            ->every(fn (string $key): bool => filled(config("google-calendar.$key")));
    }
}
