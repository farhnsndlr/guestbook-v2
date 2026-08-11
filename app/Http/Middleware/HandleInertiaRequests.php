<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->getRoleNames(),
                    'permissions' => $user->getAllPermissions()->pluck('name'),
                ] : null,
                'can' => [
                    // Backend-computed capability consumed by the admin layout to
                    // gate the Manajemen Pengguna nav item (Administrator only).
                    // Guarded so a database without seeded permissions (e.g. test
                    // environments) degrades to "cannot manage" instead of throwing.
                    'manageUsers' => $this->canManageUsers($user),
                ],
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Whether the authenticated user may manage users. Wrapped so a missing
     * users.view permission row (unseeded DB) yields false, never an exception.
     */
    private function canManageUsers(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->can('viewAny', \App\Models\User::class);
        } catch (\Throwable) {
            return false;
        }
    }
}
