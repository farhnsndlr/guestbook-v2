<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\DashboardService;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\TeamAttendanceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(protected DashboardService $dashboard) {}

    /**
     * Show the operational dashboard.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Dashboard access requires the DASHBOARD_VIEW capability. RV, Staff,
        // Administrator, and Front Office all hold it; role-less authenticated
        // users are denied the global operational dashboard.
        if (! $user || ! $user->hasPermissionTo(PermissionName::DASHBOARD_VIEW->value)) {
            abort(403);
        }

        // Visitor dashboard. An RV without a linked Visitor profile is denied —
        // never a global fallback.
        if ($user && $user->hasRole('Registered Visitor')) {
            abort_unless($user->visitor !== null, 403);

            $visitor = $user->visitor;

            // Route incomplete profiles to the completion/profile page
            if (! $visitor->isProfileComplete()) {
                return redirect()
                    ->route('profile.edit')
                    ->with('error', 'Lengkapi data diri Anda terlebih dahulu.');
            }

            $latestAppointments = Appointment::where('visitor_id', $visitor->id)
                ->with('service:id,code,name')
                ->latest('scheduled_at')
                ->take(5)
                ->get()
                ->makeHidden(['staff_id', 'original_staff_id', 'team_id', 'assigned_by', 'assigned_at']);

            $completedAppointmentsWithoutFeedback = Appointment::where('visitor_id', $visitor->id)
                ->where('status', AppointmentStatus::COMPLETED->value)
                ->whereDoesntHave('feedback')
                ->with('service:id,code,name')
                ->latest('completed_at')
                ->get()
                ->makeHidden(['staff_id', 'original_staff_id', 'team_id', 'assigned_by', 'assigned_at']);

            return Inertia::render('dashboard/visitor', [
                'latestAppointments' => $latestAppointments,
                'completedAppointmentsWithoutFeedback' => $completedAppointmentsWithoutFeedback,
            ]);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'visit_date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'preset' => ['nullable', 'string', 'in:today,7_days,this_month,3_months,this_year,custom'],
            'employee_id' => ['prohibited'],
        ]);
        $activeDate = Carbon::parse($validated['date'] ?? $validated['visit_date'] ?? Carbon::today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta');

        $layoutVariant = match (true) {
            $user->hasRole(RoleName::STAFF->value) => 'staff',
            $user->hasRole(RoleName::FRONT_OFFICE->value) => 'front_office',
            default => 'admin',
        };

        $leadershipServiceProp = null;
        if ($user->can(PermissionName::LeadershipCorrespondenceManage->value) || $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value])) {
            $todayAvailability = app(LeadershipServiceAvailabilityService::class)->getForDate($activeDate->toDateString());
            $isActive = $todayAvailability?->status === 'active';
            $openedBy = $todayAvailability?->opener?->name ?? $todayAvailability?->activator?->name;
            $openedAt = $todayAvailability?->opened_at?->timezone('Asia/Jakarta')->format('H:i')
                ?? $todayAvailability?->activated_at?->timezone('Asia/Jakarta')->format('H:i');

            $leadershipServiceProp = [
                'active' => $isActive,
                'is_active' => $isActive,
                'status' => $todayAvailability?->status ?? 'inactive',
                'opened_by' => $openedBy,
                'activated_by' => $openedBy,
                'opened_at' => $openedAt,
                'activated_at' => $openedAt,
                'can_manage' => $user->can(PermissionName::LeadershipCorrespondenceManage->value),
            ];
        }

        $dashboardProps = [
            'summary' => $this->dashboard->summary($user, $activeDate),
            'latestAppointments' => $this->dashboard->latestAppointments($user, $activeDate),
            'latestVisits' => $this->dashboard->latestVisits($user, $activeDate),
            'queue' => $this->dashboard->queue($user, $activeDate),
            'activeDate' => $activeDate->toDateString(),
            'latestFeedback' => $user->hasRole(RoleName::FRONT_OFFICE->value)
                ? collect()
                : $this->dashboard->latestFeedback($user, $activeDate),
            'can' => [
                'create_visit' => $request->user()?->can('create', Visit::class) ?? false,
            ],
            'staff_profile_linked' => $this->staffProfileLinked($user),
            ...($user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]) ? [
                'team_attendance_summary' => app(TeamAttendanceService::class)->summary(
                    app(TeamAttendanceService::class)->rows(['date' => $activeDate->toDateString()]),
                ),
            ] : []),
            'leadership_service' => $leadershipServiceProp,
            'leadershipServiceAvailability' => $leadershipServiceProp,
            'layout_variant' => $layoutVariant,
        ];

        return Inertia::render('dashboard/index', $dashboardProps);
    }

    /**
     * Calendar events for the authenticated user's month, scoped exactly like
     * the operational dashboard. Registered Visitors use a separate visitor
     * dashboard and never get the staff calendar; role-less authenticated users
     * are denied the same way index() denies the operational dashboard.
     */
    public function calendar(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user
            || ! $user->hasPermissionTo(PermissionName::DASHBOARD_VIEW->value)
            || $user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            abort(403);
        }

        $monthInput = $request->input('month');
        $month = ($monthInput && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthInput))
            ? Carbon::parse($monthInput)
            : Carbon::now();

        return response()->json($this->dashboard->calendarEvents($user, $month));
    }

    /**
     * A Staff-role user whose account is not linked to a Staff profile must not
     * be presented with empty operational data. Their dashboard is scoped to
     * nothing (see DashboardService), so surface the unlinked state explicitly.
     */
    private function staffProfileLinked(?User $user): bool
    {
        if (! $user || ! $user->hasRole(RoleName::STAFF->value)) {
            return true;
        }

        if ($user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value])) {
            return true;
        }

        if ($user->staff !== null) {
            return true;
        }

        return Staff::where('email', $user->email)->exists();
    }
}
