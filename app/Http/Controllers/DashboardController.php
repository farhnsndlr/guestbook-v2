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
use App\Services\ServiceMonitoringService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboard,
        protected ServiceMonitoringService $monitoring,
    ) {}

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
                ->with(['service', 'staff'])
                ->latest('scheduled_at')
                ->take(5)
                ->get();

            $completedAppointmentsWithoutFeedback = Appointment::where('visitor_id', $visitor->id)
                ->where('status', AppointmentStatus::COMPLETED->value)
                ->whereDoesntHave('feedback')
                ->with(['service', 'staff'])
                ->latest('completed_at')
                ->get();

            return Inertia::render('dashboard/visitor', [
                'latestAppointments' => $latestAppointments,
                'completedAppointmentsWithoutFeedback' => $completedAppointmentsWithoutFeedback,
            ]);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'visit_date' => ['nullable', 'date_format:Y-m-d'],
            'employee_id' => ['prohibited'],
        ]);
        $activeDate = Carbon::parse($validated['date'] ?? Carbon::today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta');
        $visitDate = Carbon::parse($validated['visit_date'] ?? $validated['date'] ?? Carbon::today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta');

        $layoutVariant = match (true) {
            $user->hasRole(RoleName::STAFF->value) => 'staff',
            $user->hasRole(RoleName::FRONT_OFFICE->value) => 'front_office',
            default => 'admin',
        };

        $dashboardProps = [
            'summary' => $this->dashboard->summary($user, $activeDate),
            'latestAppointments' => $this->dashboard->latestAppointments($user, $activeDate),
            'latestVisits' => $this->dashboard->latestVisits($user, $visitDate),
            'queue' => $this->dashboard->queue($user, $visitDate),
            'activeDate' => $activeDate->toDateString(),
            'visitDate' => $visitDate->toDateString(),
            'latestFeedback' => $user->hasRole(RoleName::FRONT_OFFICE->value)
                ? collect()
                : $this->dashboard->latestFeedback($user, $activeDate),
            'can' => [
                'create_visit' => $request->user()?->can('create', Visit::class) ?? false,
            ],
            'staff_profile_linked' => $this->staffProfileLinked($user),
            'layout_variant' => $layoutVariant,
        ];

        if ($user->can(PermissionName::MONITORING_VIEW->value)) {
            $filters = $this->monitoring->normalizeFilters([
                'start_date' => $activeDate->toDateString(),
                'end_date' => $activeDate->toDateString(),
            ]);
            $dashboardProps['monitoringInsight'] = [
                'attention_count' => $this->monitoring->evaluationSummary($filters)['attention']['count'],
                'filters' => $filters,
            ];
        }

        if ($user->hasRole(RoleName::ADMINISTRATOR->value)) {
            try {
                $dashboardProps['feedbackByTeam'] = $this->dashboard->feedbackByTeam($user);
            } catch (Throwable $exception) {
                report($exception);
                $dashboardProps['feedbackByTeam'] = null;
            }
        }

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
