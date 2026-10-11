<?php

namespace App\Http\Responses;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        assert($request instanceof Request);

        $user = $request->user();

        if ($user instanceof User && $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
            $request->session()->forget('url.intended');

            return redirect()->route('leadership-correspondences.index');
        }

        // If the user is a Registered Visitor or if intended URL is /janji-temu,
        // discard intended URL so user always lands directly on their role's dashboard.
        if ($user?->hasRole(RoleName::REGISTERED_VISITOR->value) || $this->shouldDiscardIntendedUrl($request)) {
            $request->session()->forget('url.intended');

            return redirect(Fortify::redirects('login'));
        }

        return redirect()->intended(Fortify::redirects('login'));
    }

    private function shouldDiscardIntendedUrl(Request $request): bool
    {
        $intended = $request->session()->get('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;

        return $path === '/janji-temu';
    }
}
