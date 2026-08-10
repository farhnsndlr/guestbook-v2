<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Visit;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboard,
    ) {}

    /**
     * Show the operational dashboard.
     */
    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();

        // Visitor dashboard
        if ($user && $user->hasRole('Registered Visitor')) {
            $visitor = $user->visitor;

            // Route incomplete profiles to the completion/profile page
            if (! $visitor || ! $visitor->isProfileComplete()) {
                return redirect()
                    ->route('profile.edit')
                    ->with('error', 'Lengkapi data diri Anda terlebih dahulu.');
            }

            $latestAppointments = [];
            if ($user->visitor) {
                $latestAppointments = Appointment::where('visitor_id', $user->visitor->id)
                    ->with(['service', 'staff'])
                    ->latest('scheduled_at')
                    ->take(3)
                    ->get();
            }

            return Inertia::render('dashboard/visitor', [
                'latestAppointments' => $latestAppointments,
            ]);
        }

        return Inertia::render('dashboard/index', [
            'summary' => $this->dashboard->summary($user),
            'latestAppointments' => $this->dashboard->latestAppointments($user),
            'latestVisits' => $this->dashboard->latestVisits($user),
            'latestFeedback' => $this->dashboard->latestFeedback($user),
            'can' => [
                'create_visit' => $request->user()?->can('create', Visit::class) ?? false,
            ],
            'staff_profile_linked' => $this->staffProfileLinked($user),
            // Sidebar variant is a layout concern, chosen by the backend so React
            // never branches on role. Only the Staff role gets the operational
            // staff sidebar; everyone else keeps the admin one.
            'layout_variant' => $user->hasRole(RoleName::STAFF->value) ? 'staff' : 'admin',
        ]);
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

        return $user->staff !== null;
    }
}
