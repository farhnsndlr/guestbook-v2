<?php

namespace App\Http\Controllers\Settings;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\GoogleCalendarConnection;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class GoogleCalendarController extends Controller
{
    private const STATE_SESSION_KEY = 'google_calendar_oauth_state';

    private const CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.events.owned';

    private const SCOPES = ['openid', 'email', self::CALENDAR_SCOPE];

    public function edit(Request $request): Response
    {
        $this->authorizeManagement($request);
        $connection = GoogleCalendarConnection::query()->with('connectedBy:id,name')->first();

        return Inertia::render('settings/google-calendar', [
            'enabled' => (bool) config('google-calendar.enabled'),
            'configured' => $this->isConfigured(),
            'calendarId' => config('google-calendar.calendar_id'),
            'timezone' => config('google-calendar.timezone'),
            'connection' => $connection ? [
                'status' => $connection->status,
                'email' => $connection->google_email,
                'connectedBy' => $connection->connectedBy?->name,
                'connectedAt' => $connection->connected_at?->toIso8601String(),
                'disconnectedAt' => $connection->disconnected_at?->toIso8601String(),
                'errorCode' => $connection->error_code,
            ] : null,
        ]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        $this->authorizeManagement($request);

        if (! config('google-calendar.enabled') || ! $this->isConfigured()) {
            return back()->with('error', 'Konfigurasi Google Calendar belum lengkap atau dinonaktifkan.');
        }

        $state = Str::random(64);
        $request->session()->put(self::STATE_SESSION_KEY, [
            'value' => hash('sha256', $state),
            'user_id' => $request->user()->getAuthIdentifier(),
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        $query = http_build_query([
            'client_id' => config('google-calendar.client_id'),
            'redirect_uri' => route('google-calendar.callback'),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent',
            'state' => $state,
        ], encoding_type: PHP_QUERY_RFC3986);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $this->authorizeManagement($request);
        $storedState = $request->session()->pull(self::STATE_SESSION_KEY);

        if (! is_array($storedState)
            || ! is_string($request->query('state'))
            || ! hash_equals((string) ($storedState['value'] ?? ''), hash('sha256', $request->query('state')))
            || (int) ($storedState['user_id'] ?? 0) !== (int) $request->user()->getAuthIdentifier()
            || (int) ($storedState['expires_at'] ?? 0) < now()->timestamp) {
            return $this->failure('invalid_state', 'Permintaan otorisasi Google tidak valid atau telah kedaluwarsa.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->failure('consent_denied', 'Otorisasi Google Calendar dibatalkan atau gagal.');
        }

        if (! config('google-calendar.enabled') || ! $this->isConfigured()) {
            return $this->failure('configuration_incomplete', 'Konfigurasi Google Calendar belum lengkap atau dinonaktifkan.');
        }

        try {
            $tokenResponse = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('google-calendar.client_id'),
                'client_secret' => config('google-calendar.client_secret'),
                'code' => $request->string('code')->toString(),
                'grant_type' => 'authorization_code',
                'redirect_uri' => route('google-calendar.callback'),
            ])->throw();

            $accessToken = $tokenResponse->json('access_token');
            $returnedRefreshToken = $tokenResponse->json('refresh_token');
            $scopes = preg_split('/\s+/', trim((string) $tokenResponse->json('scope', ''))) ?: [];

            if (! is_string($accessToken) || $accessToken === '' || ! in_array(self::CALENDAR_SCOPE, $scopes, true)) {
                return $this->failure('insufficient_scope', 'Izin Google Calendar yang diperlukan tidak diberikan.');
            }

            $profileResponse = Http::withToken($accessToken)->timeout(10)
                ->get('https://openidconnect.googleapis.com/v1/userinfo')->throw();
            $subject = $profileResponse->json('sub');
            $email = $profileResponse->json('email');

            if (! is_string($subject) || $subject === '' || ! is_string($email)
                || strcasecmp($email, (string) config('google-calendar.organizer_email')) !== 0) {
                return $this->failure('organizer_mismatch', 'Akun Google bukan akun organizer yang dikonfigurasi.');
            }

            Http::withToken($accessToken)->timeout(10)->get(
                'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode((string) config('google-calendar.calendar_id')).'/events',
                ['maxResults' => 1, 'singleEvents' => 'true', 'timeZone' => config('google-calendar.timezone')],
            )->throw();

            DB::transaction(function () use ($request, $subject, $email, $accessToken, $returnedRefreshToken, $tokenResponse, $scopes): void {
                $connection = GoogleCalendarConnection::query()->where('singleton_key', 1)->lockForUpdate()->first();
                $sameAccountAndCalendar = $connection?->google_subject === $subject
                    && $connection->calendar_id === config('google-calendar.calendar_id');
                $refreshToken = is_string($returnedRefreshToken) && $returnedRefreshToken !== ''
                    ? $returnedRefreshToken
                    : ($sameAccountAndCalendar ? $connection?->refresh_token : null);

                if (! is_string($refreshToken) || $refreshToken === '') {
                    throw new \DomainException('refresh_token_required');
                }

                $generation = ($connection?->generation ?? 0) + 1;
                $values = [
                    'connected_by' => $request->user()->getAuthIdentifier(),
                    'generation' => $generation,
                    'google_subject' => $subject,
                    'google_email' => $email,
                    'calendar_id' => config('google-calendar.calendar_id'),
                    'status' => 'connected',
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_expires_at' => now()->addSeconds((int) $tokenResponse->json('expires_in', 3600)),
                    'scopes' => array_values($scopes),
                    'connected_at' => now(),
                    'disconnected_at' => null,
                    'error_code' => null,
                ];

                if ($connection) {
                    $connection->update($values);
                } else {
                    GoogleCalendarConnection::query()->create(['singleton_key' => 1, ...$values]);
                }
            }, 3);
        } catch (Throwable $exception) {
            $code = $exception instanceof \DomainException ? $exception->getMessage() : ($exception instanceof QueryException ? 'connection_conflict' : 'google_request_failed');
            Log::warning('Google Calendar connection failed', ['code' => $code, 'exception' => $exception::class]);

            return $this->failure($code, $code === 'refresh_token_required'
                ? 'Google tidak mengembalikan refresh token. Cabut akses aplikasi di akun Google lalu hubungkan kembali.'
                : 'Google Calendar tidak dapat dihubungkan. Silakan coba lagi.');
        }

        return redirect()->route('google-calendar.edit')->with('success', 'Google Calendar berhasil dihubungkan.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->authorizeManagement($request);
        $token = DB::transaction(function (): ?string {
            $connection = GoogleCalendarConnection::query()->where('singleton_key', 1)->lockForUpdate()->first();

            if (! $connection || $connection->status === 'disconnected') {
                return null;
            }

            $token = $connection->refresh_token ?: $connection->access_token;
            $connection->update([
                'generation' => ($connection->generation ?? 0) + 1,
                'status' => 'disconnected',
                'access_token' => null,
                'refresh_token' => null,
                'token_expires_at' => null,
                'scopes' => null,
                'disconnected_at' => now(),
                'error_code' => null,
            ]);

            return $token;
        }, 3);

        if ($token === null) {
            return redirect()->route('google-calendar.edit')->with('error', 'Google Calendar belum terhubung.');
        }

        try {
            $revoked = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $token])->successful();
        } catch (Throwable $exception) {
            $revoked = false;
            Log::warning('Google Calendar revocation request failed', ['exception' => $exception::class]);
        }

        return redirect()->route('google-calendar.edit')->with(
            $revoked ? 'success' : 'error',
            $revoked
                ? 'Koneksi lokal dihentikan dan akses Google berhasil dicabut.'
                : 'Koneksi lokal dihentikan dan kredensial dihapus, tetapi Google tidak mengonfirmasi pencabutan akses.',
        );
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()?->hasRole(RoleName::ADMINISTRATOR->value)
            && $request->user()?->can(PermissionName::GoogleCalendarManage->value), 403);
    }

    private function isConfigured(): bool
    {
        return collect(['client_id', 'client_secret', 'organizer_email', 'calendar_id', 'timezone'])
            ->every(fn (string $key): bool => filled(config("google-calendar.$key")));
    }

    private function failure(string $code, string $message): RedirectResponse
    {
        GoogleCalendarConnection::query()->where('singleton_key', 1)->update(['error_code' => $code]);

        return redirect()->route('google-calendar.edit')->with('error', $message);
    }
}
