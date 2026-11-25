<?php

namespace App\Http\Controllers\Auth;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to the Google authentication consent screen.
     */
    public function redirect(Request $request): SymfonyResponse
    {
        $canonicalOrigin = $this->canonicalCallbackOrigin();

        if ($canonicalOrigin !== null && strtolower($request->getSchemeAndHttpHost()) !== $canonicalOrigin) {
            return redirect()->away($canonicalOrigin.route('auth.google', absolute: false));
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the authentication callback from Google.
     */
    public function callback(Request $request): RedirectResponse
    {
        try {
            /** @var \Laravel\Socialite\Contracts\User $googleUser */
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            Log::warning('Google OAuth callback encountered an error or was cancelled', [
                'message' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('login')
                ->with('error', 'Autentikasi dengan Google dibatalkan atau gagal. Silakan coba lagi.');
        }

        $providerId = $googleUser->getId();
        $rawEmail = $googleUser->getEmail();
        $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
        $name = $googleUser->getName();

        if (empty($providerId) || $email === '' || empty($name)) {
            return redirect()
                ->route('login')
                ->with('error', 'Autentikasi dengan Google dibatalkan atau gagal. Silakan coba lagi.');
        }

        // 1. Existing Social Account
        $socialAccount = SocialAccount::where('provider', 'google')
            ->where('provider_id', $providerId)
            ->first();

        if ($socialAccount && $socialAccount->user) {
            $user = $socialAccount->user;

            Auth::login($user, remember: true);
            $request->session()->regenerate();

            return $this->redirectAfterLogin($request, $user);
        }

        // 2. Existing Email without Social Account -> Link account
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            DB::transaction(function () use ($existingUser, $providerId) {
                SocialAccount::firstOrCreate([
                    'provider' => 'google',
                    'provider_id' => $providerId,
                ], [
                    'user_id' => $existingUser->id,
                ]);
            });

            Auth::login($existingUser, remember: true);
            $request->session()->regenerate();

            return $this->redirectAfterLogin($request, $existingUser);
        }

        // 3. New User -> Create as Registered Visitor with verified email, Visitor profile and SocialAccount
        try {
            $newUser = DB::transaction(function () use ($name, $email, $providerId) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Str::password(32),
                ]);

                // Socialite's Google provider returns an email from Google's authenticated identity.
                $user->forceFill(['email_verified_at' => now()])->save();

                $user->assignRole(RoleName::REGISTERED_VISITOR->value);

                Visitor::create([
                    'user_id' => $user->id,
                    'name' => $name,
                    'email' => strtolower(trim($email)),
                    'phone' => '-',
                    'is_active' => true,
                ]);

                SocialAccount::create([
                    'user_id' => $user->id,
                    'provider' => 'google',
                    'provider_id' => $providerId,
                ]);

                return $user;
            });
        } catch (RoleDoesNotExist $exception) {
            Log::critical('Google OAuth registration failed because required role is missing', [
                'role' => RoleName::REGISTERED_VISITOR->value,
                'guard' => 'web',
                'message' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('login')
                ->with('error', 'Konfigurasi akun pengunjung belum tersedia. Silakan hubungi administrator.');
        }

        Auth::login($newUser, remember: true);
        $request->session()->regenerate();

        return $this->redirectAfterLogin($request, $newUser);
    }

    /**
     * Redirect the user after successful authentication matching the existing role flow.
     */
    private function redirectAfterLogin(Request $request, User $user): RedirectResponse
    {
        if ($user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
            $request->session()->forget('url.intended');

            return redirect()->route('secretary.dashboard');
        }

        // If the user is a Registered Visitor or if intended URL is /janji-temu,
        // discard intended URL so user lands directly on their dashboard / profile completion.
        if ($user->hasRole(RoleName::REGISTERED_VISITOR->value) || $this->shouldDiscardIntendedUrl($request)) {
            $request->session()->forget('url.intended');

            return redirect()->route('dashboard');
        }

        return redirect()->intended(route('dashboard'));
    }

    private function shouldDiscardIntendedUrl(Request $request): bool
    {
        $intended = $request->session()->get('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;

        return $path === '/janji-temu';
    }

    private function canonicalCallbackOrigin(): ?string
    {
        $redirectUri = config('services.google.redirect');

        if (! is_string($redirectUri) || $redirectUri === '') {
            return null;
        }

        $parts = parse_url($redirectUri);

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;

        $isDefaultPort = ($scheme === 'http' && $port === 80)
            || ($scheme === 'https' && $port === 443);

        return $port !== null && ! $isDefaultPort
            ? "{$scheme}://{$host}:{$port}"
            : "{$scheme}://{$host}";
    }
}
