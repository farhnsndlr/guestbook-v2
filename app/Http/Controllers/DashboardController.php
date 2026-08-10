<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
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
    public function index(Request $request): Response
    {
        $user = $request->user();

        // Visitor dashboard
        if ($user && $user->hasRole('Registered Visitor')) {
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
        ]);
    }
}
