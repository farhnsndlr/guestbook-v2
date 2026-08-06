<?php

namespace App\Http\Controllers;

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
        return Inertia::render('dashboard/index', [
            'summary' => $this->dashboard->summary(),
            'latestAppointments' => $this->dashboard->latestAppointments(),
            'latestVisits' => $this->dashboard->latestVisits(),
            'latestFeedback' => $this->dashboard->latestFeedback(),
        ]);
    }
}
