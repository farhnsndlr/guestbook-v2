<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Visit;
use Illuminate\Support\Collection;

class MeetingMilestoneService
{
    /**
     * Build user-facing milestones without changing granular audit logs.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forVisit(Visit $visit): Collection
    {
        $created = collect([[
            'id' => "created-{$visit->id}",
            'previous_status' => null,
            'new_status' => 'Created',
            'remarks' => null,
            'actor' => null,
            'created_at' => $visit->created_at?->toISOString(),
        ]]);

        $transitions = $visit->logs
            ->filter(fn ($log): bool => in_array($log->new_status, ['Verified', 'In Service', 'Completed'], true))
            ->map(function ($log) use ($visit): array {
                [$previousStatus, $newStatus] = match ($log->new_status) {
                    'Created' => [null, 'Created'],
                    'Verified' => ['Created', 'Verified'],
                    'In Service' => ['Verified', 'Meeting Started'],
                    'Completed' => ['Meeting Started', 'Completed'],
                };

                return [
                    'id' => $log->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $newStatus,
                    'remarks' => $log->remarks,
                    'actor' => $log->actor,
                    'created_at' => $log->new_status === 'In Service' && $visit->started_at
                        ? $visit->started_at?->toISOString()
                        : $log->created_at?->toISOString(),
                ];
            });

        return $created->concat($transitions)->values();
    }

    /**
     * Build user-facing milestones without changing granular audit logs.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forAppointment(Appointment $appointment): Collection
    {
        $created = collect([[
            'id' => "created-{$appointment->id}",
            'previous_status' => null,
            'new_status' => 'Created',
            'remarks' => null,
            'actor' => null,
            'created_at' => $appointment->created_at?->toISOString(),
        ]]);

        $transitions = $appointment->logs
            ->filter(fn ($log): bool => in_array($log->new_status, ['Approved', 'In Progress', 'Completed'], true))
            ->map(function ($log) use ($appointment): array {
                [$previousStatus, $newStatus] = match ($log->new_status) {
                    'Approved' => ['Created', 'Verified'],
                    'In Progress' => ['Verified', 'Meeting Started'],
                    'Completed' => ['Meeting Started', 'Completed'],
                };

                return [
                    'id' => $log->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $newStatus,
                    'remarks' => $log->remarks,
                    'actor' => $log->actor,
                    'created_at' => $log->new_status === 'In Progress' && $appointment->started_at
                        ? $appointment->started_at?->toISOString()
                        : $log->created_at?->toISOString(),
                ];
            });

        return $created->concat($transitions)->values();
    }
}
