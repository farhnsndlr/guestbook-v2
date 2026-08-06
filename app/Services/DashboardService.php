<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Get daily operational summary counts.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $today = now()->startOfDay();

        return [
            'total_visits_today' => Visit::whereDate('created_at', today())->count(),
            'appointments_today' => Appointment::whereDate('scheduled_at', today())->count(),
            'walk_in_today' => Visit::whereDate('created_at', today())->where('visit_source', 'Walk-in')->count(),
            'waiting' => Visit::where('visit_status', 'Waiting')->count(),
            'in_service' => Visit::where('visit_status', 'In Service')->count(),
            'completed' => Visit::where('visit_status', 'Completed')->whereDate('created_at', today())->count(),
            'no_show' => Appointment::where('status', 'No Show')->whereDate('scheduled_at', today())->count(),
        ];
    }

    /**
     * Latest 10 appointments across all statuses.
     */
    public function latestAppointments()
    {
        return Appointment::with(['visitor:id,name', 'staff:id,name', 'service:id,code,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * Latest 10 visits across all statuses.
     */
    public function latestVisits()
    {
        return Visit::with(['visitor:id,name', 'staff:id,name', 'service:id,code,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * Latest 10 feedback with visitor name.
     */
    public function latestFeedback()
    {
        return Feedback::with(['visit.visitor:id,name'])
            ->orderByDesc('submitted_at')
            ->limit(10)
            ->get();
    }
}
