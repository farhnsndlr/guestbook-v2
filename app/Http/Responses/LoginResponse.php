<?php

namespace App\Http\Responses;

use App\Enums\RoleName;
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

        if ($this->shouldDiscardVisitorOnlyIntendedUrl($request)) {
            $request->session()->forget('url.intended');

            return redirect(Fortify::redirects('login'));
        }

        return redirect()->intended(Fortify::redirects('login'));
    }

    private function shouldDiscardVisitorOnlyIntendedUrl(Request $request): bool
    {
        $intended = $request->session()->get('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
        $user = $request->user();

        return $path === '/janji-temu'
            && $user !== null
            && ! $user->hasRole(RoleName::REGISTERED_VISITOR->value);
    }
}
