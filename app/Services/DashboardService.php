<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DashboardService
{
    /**
     * Get daily operational summary counts.
     *
     * @return array<string, int>
     */
    public function summary(User $user): array
    {
        return [
            'total_visits_today' => $this->visitQuery($user)->whereDate('created_at', today())->count(),
            'appointments_today' => $this->appointmentQuery($user)->whereDate('scheduled_at', today())->count(),
            'walk_in_today' => $this->visitQuery($user)->whereDate('created_at', today())->where('visit_source', 'Walk-in')->count(),
            'waiting' => $this->visitQuery($user)->where('visit_status', 'Waiting')->count(),
            'in_service' => $this->visitQuery($user)->where('visit_status', 'In Service')->count(),
            'completed' => $this->visitQuery($user)->where('visit_status', 'Completed')->whereDate('created_at', today())->count(),
            'no_show' => $this->appointmentQuery($user)->where('status', 'No Show')->whereDate('scheduled_at', today())->count(),
        ];
    }

    /**
     * Latest 10 appointments across all statuses.
     *
     * @return Collection<int, Appointment>
     */
    public function latestAppointments(User $user): Collection
    {
        return $this->appointmentQuery($user)
            ->with(['visitor:id,name', 'staff:id,name', 'service:id,code,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * Latest 10 visits across all statuses.
     *
     * @return Collection<int, Visit>
     */
    public function latestVisits(User $user): Collection
    {
        return $this->visitQuery($user)
            ->with(['visitor:id,name', 'staff:id,name', 'service:id,code,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * Latest 10 feedback with visitor name.
     *
     * @return Collection<int, Feedback>
     */
    public function latestFeedback(User $user): Collection
    {
        return $this->feedbackQuery($user)
            ->with(['visit.visitor:id,name'])
            ->orderByDesc('submitted_at')
            ->limit(10)
            ->get();
    }

    /**
     * @return Builder<Appointment>
     */
    private function appointmentQuery(User $user): Builder
    {
        $query = Appointment::query();
        $staffId = $this->staffScopeId($user);

        if ($staffId !== null) {
            $query->where('staff_id', $staffId);
        }

        if ($this->requiresStaffScope($user) && $staffId === null) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * @return Builder<Visit>
     */
    private function visitQuery(User $user): Builder
    {
        $query = Visit::query();
        $staffId = $this->staffScopeId($user);

        if ($staffId !== null) {
            $query->where('staff_id', $staffId);
        }

        if ($this->requiresStaffScope($user) && $staffId === null) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * @return Builder<Feedback>
     */
    private function feedbackQuery(User $user): Builder
    {
        $query = Feedback::query();
        $staffId = $this->staffScopeId($user);

        if ($staffId !== null) {
            $query->whereHas('visit', fn (Builder $visitQuery) => $visitQuery->where('staff_id', $staffId));
        }

        if ($this->requiresStaffScope($user) && $staffId === null) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function staffScopeId(User $user): ?string
    {
        if (! $this->requiresStaffScope($user)) {
            return null;
        }

        return $user->staff()->value('id');
    }

    private function requiresStaffScope(User $user): bool
    {
        return $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([
                RoleName::ADMINISTRATOR->value,
                RoleName::FRONT_OFFICE->value,
                RoleName::MANAGEMENT->value,
            ]);
    }
}
