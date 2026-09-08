<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DashboardService
{
    /**
     * Get operational summary counts using the same role/staff scope as the
     * latest-record sections. Primary KPI totals and operational status metrics
     * cover the full scoped data.
     *
     * @return array<string, int>
     */
    public function summary(User $user, Carbon $activeDate): array
    {
        $appointments = fn (): Builder => $this->applyDateScope($this->appointmentQuery($user), 'scheduled_at', $activeDate);
        $visits = fn (): Builder => $this->applyDateScope($this->visitQuery($user), 'arrived_at', $activeDate);
        $waitingAppointments = $appointments()
            ->where('status', AppointmentStatus::PENDING->value)
            ->count();
        $waitingVisits = $visits()
            ->where('visit_status', VisitStatus::WAITING->value)
            ->count();

        $inProgressAppointments = $appointments()
            ->where('status', AppointmentStatus::IN_PROGRESS->value)
            ->count();
        $inServiceVisits = $visits()
            ->where('visit_status', VisitStatus::IN_SERVICE->value)
            ->count();

        $completedAppointments = $this->applyDateScope($this->appointmentQuery($user), 'completed_at', $activeDate)
            ->where('status', AppointmentStatus::COMPLETED->value)
            ->count();
        $completedVisits = $this->applyDateScope($this->visitQuery($user), 'completed_at', $activeDate)
            ->where('visit_status', VisitStatus::COMPLETED->value)
            ->count();

        $walkInCount = $visits()
            ->where('visit_source', VisitSource::WALK_IN->value)
            ->count();

        return [
            'total_visits' => $visits()->count(),
            'total_appointments' => $appointments()->count(),
            'walk_in' => $walkInCount,
            'walk_in_today' => $walkInCount,
            'waiting' => $waitingAppointments + $waitingVisits,
            'in_service' => $inServiceVisits + $inProgressAppointments,
            'completed' => $completedVisits + $completedAppointments,
            'rejected' => $appointments()
                ->where('status', AppointmentStatus::REJECTED->value)
                ->count(),
            'no_show' => $appointments()
                ->where('status', AppointmentStatus::NO_SHOW->value)
                ->count(),
        ];
    }

    /**
     * Latest 10 appointments across all statuses.
     *
     * @return Collection<int, Appointment>
     */
    public function latestAppointments(User $user, Carbon $activeDate): Collection
    {
        return $this->applyDateScope($this->appointmentQuery($user), 'scheduled_at', $activeDate)
            ->with(['visitor:id,name,institution_name', 'staff:id,name', 'service:id,code,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(function (Appointment $appointment) use ($user) {
                $appointment->setAttribute('capabilities', $this->appointmentCapabilities($user, $appointment));

                return $appointment;
            });
    }

    /**
     * Walk-in visits for one operational queue date.
     *
     * @return Collection<int, Visit>
     */
    public function latestVisits(User $user, Carbon $visitDate): Collection
    {
        return $this->visitQuery($user)
            ->where('queue_type', 'walk_in')
            ->whereDate('queue_date', $visitDate->toDateString())
            ->with(['visitor:id,name', 'staff:id,name', 'service:id,code,name'])
            ->orderBy('queue_number')
            ->limit(10)
            ->get()
            ->map(function (Visit $visit) use ($user) {
                $visit->setAttribute('capabilities', $this->visitCapabilities($user, $visit));

                return $visit;
            });
    }

    /**
     * @return array{total: int, items: array<int, array{id: string, queue_number: int, visitor_name: string, service_name: string, staff_name: string|null, status: string}>}
     */
    public function queue(User $user, Carbon $activeDate): array
    {
        $query = $this->visitQuery($user)
            ->whereNotNull('queue_type')
            ->whereNotNull('queue_number')
            ->whereNotNull('queue_date')
            ->whereDate('queue_date', $activeDate->toDateString());

        return [
            'total' => (clone $query)->count(),
            'items' => $query
                ->with(['visitor:id,name', 'service:id,name', 'staff:id,name'])
                ->orderByRaw('CASE WHEN visit_status = ? THEN 0 WHEN visit_status = ? AND queue_type = ? THEN 1 WHEN visit_status = ? THEN 2 WHEN visit_status = ? THEN 4 ELSE 3 END', [
                    VisitStatus::IN_SERVICE->value,
                    VisitStatus::WAITING->value,
                    'appointment',
                    VisitStatus::WAITING->value,
                    VisitStatus::COMPLETED->value,
                ])
                ->orderBy('arrived_at')
                ->orderBy('queue_number')
                ->limit(5)
                ->get()
                ->map(fn (Visit $visit) => [
                    'id' => $visit->id,
                    'queue_number' => $visit->queue_number,
                    'queue_code' => ($visit->queue_type === 'appointment' ? 'B-' : 'A-').str_pad((string) $visit->queue_number, 2, '0', STR_PAD_LEFT),
                    'source' => $visit->visit_source,
                    'priority' => $visit->queue_type === 'appointment',
                    'visitor_name' => $visit->visitor->name,
                    'service_name' => $visit->service->name,
                    'staff_name' => $visit->staff?->name,
                    'status' => $visit->visit_status,
                ])
                ->all(),
        ];
    }

    /**
     * Quick-action flags for an appointment, derived from the existing review
     * policy plus the current workflow status. Backend-computed; the dashboard
     * only renders what this returns, and the workflow endpoint re-enforces it.
     *
     * @return array<string, bool>
     */
    public function appointmentCapabilities(User $user, Appointment $appointment): array
    {
        $canReview = $user->can('review', $appointment);
        $canStart = $user->can('start', $appointment);
        $canComplete = $user->can('complete', $appointment);
        $canReschedule = $user->can('reschedule', $appointment);

        $timezone = config('app.timezone') ?: 'Asia/Jakarta';
        $scheduledTime = Carbon::parse($appointment->scheduled_at, $timezone);
        $now = Carbon::now($timezone);
        $timeArrived = $scheduledTime->lte($now);

        return [
            'can_approve' => $canReview && $appointment->status === AppointmentStatus::PENDING->value,
            'can_reject' => $canReview && $appointment->status === AppointmentStatus::PENDING->value,
            'can_reschedule' => $canReschedule && $appointment->status === AppointmentStatus::PENDING->value,
            'can_start' => $canStart && $appointment->status === AppointmentStatus::APPROVED->value && $timeArrived,
            'can_complete' => $canComplete && $appointment->status === AppointmentStatus::IN_PROGRESS->value,
        ];
    }

    /**
     * Quick-action flags for a visit, derived from the existing reception/update
     * policies plus the current workflow status.
     *
     * @return array<string, bool>
     */
    public function visitCapabilities(User $user, Visit $visit): array
    {
        $canReception = $user->can('reception', $visit);
        $canService = $user->can('service', $visit);

        return [
            'can_verify' => $canReception && $visit->visit_status === 'Created',
            'can_check_in' => $canReception && $visit->visit_status === 'Verified',
            'can_start_service' => $canService && $visit->visit_status === 'Waiting',
            'can_complete' => $canService && $visit->visit_status === 'In Service',
        ];
    }

    /**
     * Calendar events for one month: active appointments (Pending/Approved/In Progress/
     * Rescheduled) keyed by scheduled_at, and non-terminal visits (all but
     * Completed/Cancelled/No Show) keyed by created_at — the visit's planned
     * date. Scoped exactly like the operational dashboard. Two queries total,
     * eager-loaded, no N+1. Sends only the fields the calendar renders; no
     * visitor/identity attributes.
     *
     * @return array{month: string, events: array<int, array<string, mixed>>}
     */
    public function calendarEvents(User $user, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        $appointments = $this->appointmentQuery($user)
            ->whereIn('status', ['Pending', 'Approved', 'In Progress', 'Rescheduled'])
            ->whereBetween('scheduled_at', [$from, $to])
            ->with(['visitor:id,name', 'service:id,name'])
            ->orderBy('scheduled_at')
            ->get();

        $visits = $this->visitQuery($user)
            ->whereIn('visit_status', ['Created', 'Verified', 'Checked-in', 'Waiting', 'In Service'])
            ->whereBetween('created_at', [$from, $to])
            ->with(['visitor:id,name', 'service:id,name'])
            ->orderBy('created_at')
            ->get();

        $events = collect()
            ->concat($appointments->map(fn (Appointment $a) => [
                'id' => $a->id,
                'type' => 'appointment',
                'date' => $a->scheduled_at->format('Y-m-d'),
                'time' => $a->scheduled_at->format('H:i'),
                'title' => $a->visitor?->name,
                'service' => $a->service?->name,
                'status' => $a->status,
                'url' => route('appointments.show', $a),
            ]))
            ->concat($visits->map(fn (Visit $v) => [
                'id' => $v->id,
                'type' => 'visit',
                'date' => $v->created_at->format('Y-m-d'),
                'time' => $v->created_at->format('H:i'),
                'title' => $v->visitor?->name,
                'service' => $v->service?->name,
                'status' => $v->visit_status,
                'url' => route('visits.show', $v),
            ]))
            ->values()
            ->all();

        return ['month' => $month->format('Y-m'), 'events' => $events];
    }

    /**
     * Latest 10 feedback with visitor name.
     *
     * @return Collection<int, Feedback>
     */
    public function latestFeedback(User $user, Carbon $activeDate): Collection
    {
        return $this->applyDateScope($this->feedbackQuery($user), 'submitted_at', $activeDate)
            ->with(['visit.visitor:id,name', 'appointment.visitor:id,name'])
            ->orderByDesc('submitted_at')
            ->limit(10)
            ->get();
    }

    /**
     * Service quality evaluation feedback aggregated by position/team for the administrator dashboard.
     *
     * @return array<int, array{
     *     id: string,
     *     team: string,
     *     name: string,
     *     count: int,
     *     total_feedback: int,
     *     average_rating: float,
     *     distribution: array{1: int, 2: int, 3: int, 4: int, 5: int},
     * }>
     */
    public function feedbackByTeam(User $user, int $limit = 10): array
    {
        if (! $user->hasRole(RoleName::ADMINISTRATOR->value)) {
            return [];
        }

        return $this->feedbackQuery($user)
            ->join('visits', 'feedback.visit_id', '=', 'visits.id')
            ->join('staff', 'visits.staff_id', '=', 'staff.id')
            ->join('positions', 'staff.position_id', '=', 'positions.id')
            ->whereNull('visits.deleted_at')
            ->whereNull('staff.deleted_at')
            ->whereNull('positions.deleted_at')
            ->selectRaw('
                positions.id as position_id,
                positions.name as team,
                COUNT(feedback.id) as feedback_count,
                AVG(CAST(feedback.rating AS FLOAT)) as avg_rating,
                SUM(CASE WHEN feedback.rating = 1 THEN 1 ELSE 0 END) as star_1,
                SUM(CASE WHEN feedback.rating = 2 THEN 1 ELSE 0 END) as star_2,
                SUM(CASE WHEN feedback.rating = 3 THEN 1 ELSE 0 END) as star_3,
                SUM(CASE WHEN feedback.rating = 4 THEN 1 ELSE 0 END) as star_4,
                SUM(CASE WHEN feedback.rating = 5 THEN 1 ELSE 0 END) as star_5
            ')
            ->groupBy('positions.id', 'positions.name')
            ->orderBy('avg_rating', 'asc')
            ->orderByDesc('feedback_count')
            ->orderBy('positions.name')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'id' => (string) $row->position_id,
                'team' => (string) $row->team,
                'name' => (string) $row->team,
                'count' => (int) $row->feedback_count,
                'total_feedback' => (int) $row->feedback_count,
                'average_rating' => round((float) $row->avg_rating, 2),
                'distribution' => [
                    1 => (int) $row->star_1,
                    2 => (int) $row->star_2,
                    3 => (int) $row->star_3,
                    4 => (int) $row->star_4,
                    5 => (int) $row->star_5,
                ],
            ])
            ->all();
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
            $query->where(function (Builder $q) use ($staffId) {
                $q->whereHas('visit', fn (Builder $visitQuery) => $visitQuery->where('staff_id', $staffId))
                    ->orWhereHas('appointment', fn (Builder $apptQuery) => $apptQuery->where('staff_id', $staffId));
            });
        }

        if ($this->requiresStaffScope($user) && $staffId === null) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /** @param Builder<Appointment>|Builder<Visit>|Builder<Feedback> $query */
    private function applyDateScope(Builder $query, string $column, Carbon $activeDate): Builder
    {
        $timezone = 'Asia/Jakarta';

        return $query->whereBetween($column, [
            $activeDate->copy()->timezone($timezone)->startOfDay()->utc(),
            $activeDate->copy()->timezone($timezone)->endOfDay()->utc(),
        ]);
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
            ]);
    }
}
