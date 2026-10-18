<?php

namespace App\Http\Middleware;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Position;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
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
                    'manageStaff' => $this->canManageStaff($user),
                    'managePositions' => $this->canManagePositions($user),
                    'manageTeams' => $this->canManageTeams($user),
                    'manageServices' => $this->canManageServices($user),
                    'manageServiceOwnership' => $this->canManageServiceOwnership($user),
                    'manageServiceStaffMapping' => $this->canManageServiceStaffMapping($user),
                    'manageServiceHours' => $this->canManageServiceHours($user),
                    'viewMonitoring' => $this->canViewMonitoring($user),
                    'viewAssignedVisitors' => $this->canViewAssignedVisitors($user),
                    'manageGoogleCalendar' => $this->canManageGoogleCalendar($user),
                    'createAppointment' => $this->canCreateAppointment($user),
                ],
                'notifications' => $this->notificationData($user),
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'guestbookVisit' => $request->session()->get('guestbookVisit'),
                'requires_team_assignment' => (bool) $request->session()->get('requires_team_assignment', false),
                'provisioned_staff_id' => $request->session()->get('provisioned_staff_id'),
                'provisioned_staff_name' => $request->session()->get('provisioned_staff_name'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Whether the authenticated user may manage users. Wrapped so a missing
     * users.view permission row (unseeded DB) yields false, never an exception.
     */
    private function canManageUsers(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->can('viewAny', User::class);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may manage staff master data.
     */
    private function canManageStaff(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value) || $user->can('viewAny', Staff::class);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may manage positions (Administrator only).
     */
    private function canManagePositions(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value) || $user->can('viewAny', Position::class);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may manage teams (Administrator & Front Office).
     */
    private function canManageTeams(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->can('viewAny', Team::class)
                && ($user->hasRole(RoleName::ADMINISTRATOR->value) || $user->hasRole(RoleName::FRONT_OFFICE->value));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may manage services (Administrator only).
     */
    private function canManageServices(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value) || $user->can('viewAny', Service::class);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may manage service ownership governance.
     */
    private function canManageServiceOwnership(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value)
                || $user->can(PermissionName::SERVICES_OWNERSHIP_MANAGE->value);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may map staff to services (Administrator & Front Office).
     */
    private function canManageServiceStaffMapping(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value)
                || $user->can(PermissionName::SERVICES_STAFF_MAP->value);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the authenticated user may manage service hours (Administrator & Front Office).
     */
    private function canManageServiceHours(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value)
                || $user->hasRole(RoleName::FRONT_OFFICE->value)
                || $user->can('update', ServiceHour::class);
        } catch (\Throwable) {
            return false;
        }
    }

    private function canViewAssignedVisitors(?User $user): bool
    {
        if (! $user || ! $user->hasRole(RoleName::STAFF->value) || $user->staff === null) {
            return false;
        }

        try {
            return $user->hasPermissionTo('visitors.view');
        } catch (\Throwable) {
            return false;
        }
    }

    private function canViewMonitoring(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->can('monitoring.view');
        } catch (\Throwable) {
            return false;
        }
    }

    private function canManageGoogleCalendar(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole(RoleName::ADMINISTRATOR->value)
                && $user->can(PermissionName::GoogleCalendarManage->value);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Recent notification data for the navigation center. Only
     * internal staff receive these; Registered Visitors never see internal
     * notifications, and a Staff user without a linked profile has none.
     */
    private function notificationData(?User $user): array
    {
        if (! $user || $user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            return ['unread_count' => 0, 'items' => []];
        }

        $notifications = $user->notifications()->latest()->limit(10)->get();

        return [
            'unread_count' => $user->unreadNotifications()->count(),
            'items' => $notifications->map(function (DatabaseNotification $notification) {
                return [
                    'id' => $notification->id,
                    'title' => $notification->data['title'] ?? 'Notifikasi',
                    'message' => $notification->data['message'] ?? '',
                    'type' => $notification->type,
                    'created_at' => $notification->created_at,
                    'created_at_human' => $notification->created_at?->diffForHumans(),
                    'read_at' => $notification->read_at,
                    'url' => $notification->data['url'] ?? route('dashboard'),
                ];
            })->values(),
        ];
    }

    /**
     * Whether an appointment can currently be created (respecting service hours & break time).
     */
    private function canCreateAppointment(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            $breakService = app(ServiceBreakService::class);
            $nowWib = $breakService->currentDateTime();
            $serviceHourCheck = ServiceHour::checkIsOpen($nowWib);
            $isBreak = $breakService->isBreakTime($nowWib);

            return $serviceHourCheck['is_open'] && ! $isBreak;
        } catch (\Throwable) {
            return true;
        }
    }
}
