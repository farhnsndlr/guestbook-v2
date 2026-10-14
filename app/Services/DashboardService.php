<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
        $visits = fn (): Builder => $this->applyVisitOperationalDateScope(
            $this->visitQuery($user)->whereNull('appointment_id'),
            $activeDate,
        );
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

        $completedAppointments = $appointments()
            ->where('status', AppointmentStatus::COMPLETED->value)
            ->count();
        $completedVisits = $visits()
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
            ->with([
                'visitor:id,name,institution_name',
                'staff:id,name,is_active,deleted_at',
                'staff.services:id',
                'service:id,code,name',
            ])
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
        return $this->applyVisitOperationalDateScope(
            $this->visitQuery($user)->whereNull('appointment_id'),
            $visitDate,
        )
            ->with(['visitor:id,name', 'staff:id,name', 'service:id,code,name', 'team:id,code,name'])
            ->orderBy('queue_number')
            ->limit(10)
            ->get()
            ->map(function (Visit $visit) use ($user) {
                $visit->setAttribute('capabilities', $this->visitCapabilities($user, $visit));
                $visit->setAttribute('availability_warning', $this->visitAvailabilityWarning($visit));

                return $visit;
            });
    }

    /**
     * Combined operational activity queue. Appointment-generated Visit rows are
     * excluded because their Appointment is the canonical queue item.
     *
     * @return array{total: int, items: array<int, array<string, mixed>>}
     */
    public function queue(User $user, Carbon $activeDate): array
    {
        $visits = $this->applyVisitOperationalDateScope(
            $this->visitQuery($user)->whereNull('appointment_id'),
            $activeDate,
        )->whereNotNull('queue_number');
        $appointments = $this->applyDateScope($this->appointmentQuery($user), 'scheduled_at', $activeDate);

        $visitItems = (clone $visits)
            ->with(['visitor:id,name', 'service:id,code,name', 'staff:id,name', 'team:id,code,name'])
            ->orderBy('arrived_at')
            ->limit(10)
            ->get()
            ->map(fn (Visit $visit) => [
                'id' => $visit->id,
                'type' => 'visit',
                'identifier' => $visit->queueLabel(),
                'visitor_name' => $visit->visitor->name,
                'service_name' => $visit->service->name,
                'staff_name' => $visit->staff?->name,
                'status' => $visit->visit_status,
                'availability_warning' => $this->visitAvailabilityWarning($visit),
                'operational_at' => $visit->arrived_at?->toISOString() ?? $visit->created_at?->toISOString(),
                'priority' => match ($visit->visit_status) {
                    VisitStatus::IN_SERVICE->value => 0,
                    VisitStatus::WAITING->value, VisitStatus::CHECKED_IN->value => 1,
                    VisitStatus::VERIFIED->value, VisitStatus::CREATED->value => 2,
                    VisitStatus::COMPLETED->value => 4,
                    default => 3,
                },
            ]);

        $appointmentItems = (clone $appointments)
            ->with(['visitor:id,name', 'service:id,name', 'staff:id,name'])
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get()
            ->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'type' => 'appointment',
                'identifier' => $appointment->ticketNumber() ?? ('JT-'.strtoupper(substr($appointment->id, 0, 8))),
                'visitor_name' => $appointment->visitor->name,
                'service_name' => $appointment->service->name,
                'staff_name' => $appointment->staff?->name,
                'status' => $appointment->status,
                'operational_at' => ($appointment->started_at ?? $appointment->scheduled_at)->toISOString(),
                'priority' => match ($appointment->status) {
                    AppointmentStatus::IN_PROGRESS->value => 0,
                    AppointmentStatus::APPROVED->value, AppointmentStatus::PENDING->value, AppointmentStatus::RESCHEDULED->value => 1,
                    AppointmentStatus::COMPLETED->value, AppointmentStatus::REJECTED->value, AppointmentStatus::CANCELLED->value, AppointmentStatus::NO_SHOW->value => 4,
                    default => 3,
                },
            ]);

        return [
            'total' => (clone $visits)->count() + (clone $appointments)->count(),
            'items' => $visitItems
                ->concat($appointmentItems)
                ->sortBy([
                    ['priority', 'asc'],
                    ['operational_at', 'asc'],
                    ['identifier', 'asc'],
                ])
                ->take(15)
                ->map(fn (array $item) => collect($item)->except('priority')->all())
                ->values()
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

        $staffIsValid = $appointment->staff !== null
            && $appointment->staff->is_active
            && ! $appointment->staff->trashed()
            && $appointment->staff->services->contains('id', $appointment->service_id);

        return [
            'can_approve' => $canReview && $appointment->status === AppointmentStatus::PENDING->value,
            'can_reject' => $canReview && $appointment->status === AppointmentStatus::PENDING->value,
            'can_reschedule' => $canReschedule && $appointment->status === AppointmentStatus::PENDING->value,
            'can_start' => $canStart
                && $appointment->status === AppointmentStatus::APPROVED->value
                && $appointment->started_at === null
                && $staffIsValid,
            'can_complete' => $canComplete && $appointment->status === AppointmentStatus::IN_PROGRESS->value,
        ];
    }

    /**
     * Quick-action flags for a visit, derived from the existing reception/update
     * policies plus the current workflow status.
     *
     * @return array<string, bool>
     */
    private function visitAvailabilityWarning(Visit $visit): ?string
    {
        return $visit->team_id !== null && ($visit->team === null || ! app(ServiceAvailabilityService::class)->isTeamAvailableForVisit($visit->team, $visit))
            ? 'Tim tidak tersedia pada tanggal kunjungan.' : null;
    }

    /** @return array<string, bool> */
    public function visitCapabilities(User $user, Visit $visit): array
    {
        $canReception = $user->can('reception', $visit);
        $canService = $user->can('service', $visit);

        return [
            'can_verify' => $canReception && $visit->visit_status === 'Created',
            'can_start_service' => $canService && in_array($visit->visit_status, ['Verified', 'Checked-in', 'Waiting'], true)
                && ($visit->team_id === null || ($visit->team !== null && app(ServiceAvailabilityService::class)->isTeamAvailableForVisit($visit->team, $visit))),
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
            ->whereNotNull('queue_date')
            ->whereBetween('queue_date', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'queue_date', 'visit_status']);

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
                'date' => $v->queue_date->format('Y-m-d'),
                'time' => '',
                'title' => null,
                'service' => null,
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

    private function applyVisitOperationalDateScope(Builder $query, Carbon $activeDate): Builder
    {
        $date = $activeDate->toDateString();
        $startUtc = $activeDate->copy()->timezone('Asia/Jakarta')->startOfDay()->utc();
        $endUtc = $activeDate->copy()->timezone('Asia/Jakarta')->endOfDay()->utc();

        return $query->where(function (Builder $query) use ($date, $startUtc, $endUtc): void {
            $query->whereDate('queue_date', $date)
                ->orWhere(function (Builder $query) use ($startUtc, $endUtc): void {
                    $query->whereNull('queue_date')->whereBetween('arrived_at', [$startUtc, $endUtc]);
                });
        });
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

    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Compute analytics metrics scoped to the user's role and selected period.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     period: array{start_date: string, end_date: string, preset: string, grouping: string, label: string},
     *     popular_services: list<array{service_id: string, service_name: string, service_code: string, direct_visits: int, appointments: int, total_activity: int}>,
     *     activity_trend: ?list<array{label: string, period_key: string, direct_visits: int, appointments: int, total: int}>,
     *     feedback_summary: ?array{
     *         average_rating: ?float,
     *         total_feedback: int,
     *         distribution: array{1: int, 2: int, 3: int, 4: int, 5: int},
     *         top_service: ?array{name: string, average_rating: float, feedback_count: int},
     *         attention_service: ?array{name: string, average_rating: float, feedback_count: int},
     *     },
     *     staff_insight: ?array{
     *         total_visits: int,
     *         total_appointments: int,
     *         total_activity: int,
     *         average_rating: ?float,
     *         feedback_count: int,
     *         distribution: array{1: int, 2: int, 3: int, 4: int, 5: int},
     *     },
     * }
     */
    public function analytics(User $user, array $filters): array
    {
        $normalized = $this->normalizeAnalyticsFilters($filters);
        $startDate = Carbon::parse($normalized['start_date'], self::TIMEZONE)->startOfDay();
        $endDate = Carbon::parse($normalized['end_date'], self::TIMEZONE)->endOfDay();
        $startUtc = $startDate->copy()->utc();
        $endUtc = $endDate->copy()->utc();

        $diffInDays = $startDate->diffInDays($endDate) + 1;
        $grouping = $diffInDays <= 31 ? 'day' : ($diffInDays <= 120 ? 'week' : 'month');

        $periodLabel = $this->formatPeriodLabel($startDate, $endDate);

        $isAdmin = $user->hasRole(RoleName::ADMINISTRATOR->value);
        $isStaff = $this->requiresStaffScope($user);

        // Popular services (all roles, but staff is scoped to self)
        $popularServices = $this->calculatePopularServices($user, $startUtc, $endUtc);

        // Activity trend (Admin only)
        $activityTrend = $isAdmin
            ? $this->calculateActivityTrend($user, $startDate, $endDate, $startUtc, $endUtc, $grouping)
            : null;

        // Feedback summary (Admin only)
        $feedbackSummary = $isAdmin
            ? $this->calculateFeedbackSummary($user, $startUtc, $endUtc)
            : null;

        // Staff personal insight (Staff only)
        $staffInsight = $isStaff
            ? $this->calculateStaffInsight($user, $startUtc, $endUtc)
            : null;

        return [
            'period' => [
                'start_date' => $normalized['start_date'],
                'end_date' => $normalized['end_date'],
                'preset' => $normalized['preset'],
                'grouping' => $grouping,
                'label' => $periodLabel,
            ],
            'popular_services' => $popularServices,
            'activity_trend' => $activityTrend,
            'feedback_summary' => $feedbackSummary,
            'staff_insight' => $staffInsight,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{start_date: string, end_date: string, preset: string}
     */
    public function normalizeAnalyticsFilters(array $filters): array
    {
        $today = Carbon::today(self::TIMEZONE);
        $preset = $filters['preset'] ?? null;

        if ($preset === 'today') {
            $start = $today->copy();
            $end = $today->copy();
        } elseif ($preset === '7_days') {
            $start = $today->copy()->subDays(6);
            $end = $today->copy();
        } elseif ($preset === '3_months') {
            $start = $today->copy()->subMonths(3)->startOfDay();
            $end = $today->copy();
        } elseif ($preset === 'this_year') {
            $start = $today->copy()->startOfYear();
            $end = $today->copy();
        } elseif (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $start = Carbon::parse($filters['start_date'], self::TIMEZONE)->startOfDay();
            $end = Carbon::parse($filters['end_date'], self::TIMEZONE)->endOfDay();
            $preset = $preset ?: 'custom';
        } else {
            // Default: 'this_month'
            $preset = 'this_month';
            $start = $today->copy()->startOfMonth();
            $end = $today->copy();
        }

        if ($start->gt($end)) {
            $start = $end->copy();
        }

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'preset' => $preset,
        ];
    }

    /**
     * @return list<array{service_id: string, service_name: string, service_code: string, direct_visits: int, appointments: int, total_activity: int}>
     */
    private function calculatePopularServices(User $user, Carbon $startUtc, Carbon $endUtc): array
    {
        $directVisits = $this->visitQuery($user)
            ->whereNull('appointment_id')
            ->whereBetween('arrived_at', [$startUtc, $endUtc])
            ->selectRaw('service_id, count(*) as count')
            ->groupBy('service_id')
            ->pluck('count', 'service_id');

        $appointments = $this->appointmentQuery($user)
            ->whereBetween('scheduled_at', [$startUtc, $endUtc])
            ->selectRaw('service_id, count(*) as count')
            ->groupBy('service_id')
            ->pluck('count', 'service_id');

        $allServiceIds = $directVisits->keys()->merge($appointments->keys())->unique()->values();

        if ($allServiceIds->isEmpty()) {
            return [];
        }

        $services = Service::whereIn('id', $allServiceIds)->get(['id', 'name', 'code'])->keyBy('id');

        return $allServiceIds->map(function ($id) use ($directVisits, $appointments, $services) {
            $direct = (int) ($directVisits->get($id) ?? 0);
            $appt = (int) ($appointments->get($id) ?? 0);
            $service = $services->get($id);

            return [
                'service_id' => (string) $id,
                'service_name' => $service?->name ?? 'Layanan Tidak Dikenal',
                'service_code' => $service?->code ?? '-',
                'direct_visits' => $direct,
                'appointments' => $appt,
                'total_activity' => $direct + $appt,
            ];
        })
            ->sortByDesc('total_activity')
            ->values()
            ->take(5)
            ->all();
    }

    /**
     * @return list<array{label: string, period_key: string, direct_visits: int, appointments: int, total: int}>
     */
    private function calculateActivityTrend(User $user, Carbon $startDate, Carbon $endDate, Carbon $startUtc, Carbon $endUtc, string $grouping): array
    {
        $buckets = [];

        if ($grouping === 'day') {
            $cursor = $startDate->copy();
            while ($cursor->lte($endDate)) {
                $key = $cursor->toDateString();
                $buckets[$key] = [
                    'label' => $cursor->locale('id')->isoFormat('D MMM'),
                    'period_key' => $key,
                    'direct_visits' => 0,
                    'appointments' => 0,
                    'total' => 0,
                ];
                $cursor->addDay();
            }
        } elseif ($grouping === 'week') {
            $cursor = $startDate->copy();
            while ($cursor->lte($endDate)) {
                $wStart = $cursor->copy();
                $wEnd = $cursor->copy()->addDays(6);
                if ($wEnd->gt($endDate)) {
                    $wEnd = $endDate->copy();
                }
                $key = $wStart->toDateString();
                $buckets[$key] = [
                    'label' => $wStart->locale('id')->isoFormat('D MMM').' - '.$wEnd->locale('id')->isoFormat('D MMM'),
                    'period_key' => $key,
                    'week_start' => $wStart,
                    'week_end' => $wEnd->endOfDay(),
                    'direct_visits' => 0,
                    'appointments' => 0,
                    'total' => 0,
                ];
                $cursor->addDays(7);
            }
        } else {
            $cursor = $startDate->copy()->startOfMonth();
            $endMonth = $endDate->copy()->startOfMonth();
            while ($cursor->lte($endMonth)) {
                $key = $cursor->format('Y-m');
                $buckets[$key] = [
                    'label' => $cursor->locale('id')->isoFormat('MMM Y'),
                    'period_key' => $key,
                    'direct_visits' => 0,
                    'appointments' => 0,
                    'total' => 0,
                ];
                $cursor->addMonth();
            }
        }

        $directVisits = $this->visitQuery($user)
            ->whereNull('appointment_id')
            ->whereBetween('arrived_at', [$startUtc, $endUtc])
            ->pluck('arrived_at');

        $appointments = $this->appointmentQuery($user)
            ->whereBetween('scheduled_at', [$startUtc, $endUtc])
            ->pluck('scheduled_at');

        $populate = function ($collection, string $type) use (&$buckets, $grouping) {
            foreach ($collection as $dt) {
                if (! $dt) {
                    continue;
                }
                $local = Carbon::parse($dt)->timezone(self::TIMEZONE);

                if ($grouping === 'day') {
                    $k = $local->toDateString();
                    if (isset($buckets[$k])) {
                        $buckets[$k][$type]++;
                        $buckets[$k]['total']++;
                    }
                } elseif ($grouping === 'week') {
                    foreach ($buckets as $k => $bucket) {
                        if ($local->gte($bucket['week_start']) && $local->lte($bucket['week_end'])) {
                            $buckets[$k][$type]++;
                            $buckets[$k]['total']++;
                            break;
                        }
                    }
                } else {
                    $k = $local->format('Y-m');
                    if (isset($buckets[$k])) {
                        $buckets[$k][$type]++;
                        $buckets[$k]['total']++;
                    }
                }
            }
        };

        $populate($directVisits, 'direct_visits');
        $populate($appointments, 'appointments');

        return array_values(array_map(function ($item) {
            unset($item['week_start'], $item['week_end']);

            return $item;
        }, $buckets));
    }

    /**
     * @return array{
     *     average_rating: ?float,
     *     total_feedback: int,
     *     distribution: array{1: int, 2: int, 3: int, 4: int, 5: int},
     *     top_service: ?array{name: string, average_rating: float, feedback_count: int},
     *     attention_service: ?array{name: string, average_rating: float, feedback_count: int},
     * }
     */
    private function calculateFeedbackSummary(User $user, Carbon $startUtc, Carbon $endUtc): array
    {
        $feedbacks = $this->feedbackQuery($user)
            ->whereBetween('submitted_at', [$startUtc, $endUtc])
            ->get(['rating']);

        $totalFeedback = $feedbacks->count();
        $avgRating = $totalFeedback > 0 ? round((float) $feedbacks->avg('rating'), 2) : null;
        $distribution = [
            1 => $feedbacks->where('rating', 1)->count(),
            2 => $feedbacks->where('rating', 2)->count(),
            3 => $feedbacks->where('rating', 3)->count(),
            4 => $feedbacks->where('rating', 4)->count(),
            5 => $feedbacks->where('rating', 5)->count(),
        ];

        $topService = null;
        $attentionService = null;

        // Only compute top/attention insight if overall feedback count is representative (min 3)
        if ($totalFeedback >= 3) {
            $serviceFeedbackStats = Feedback::query()
                ->whereBetween('feedback.submitted_at', [$startUtc, $endUtc])
                ->whereNull('feedback.deleted_at')
                ->leftJoin('visits', 'feedback.visit_id', '=', 'visits.id')
                ->leftJoin('appointments', 'feedback.appointment_id', '=', 'appointments.id')
                ->where(function (Builder $q) {
                    $q->whereNotNull('visits.service_id')
                        ->orWhereNotNull('appointments.service_id');
                })
                ->selectRaw('
                    COALESCE(visits.service_id, appointments.service_id) as service_id,
                    COUNT(feedback.id) as feedback_count,
                    AVG(CAST(feedback.rating AS FLOAT)) as avg_rating
                ')
                ->groupBy(DB::raw('COALESCE(visits.service_id, appointments.service_id)'))
                ->havingRaw('COUNT(feedback.id) >= 3')
                ->get();

            if ($serviceFeedbackStats->isNotEmpty()) {
                $serviceIds = $serviceFeedbackStats->pluck('service_id');
                $services = Service::whereIn('id', $serviceIds)->get(['id', 'name'])->keyBy('id');

                $sortedTop = $serviceFeedbackStats->sortBy([
                    ['avg_rating', 'desc'],
                    ['feedback_count', 'desc'],
                ])->first();

                if ($sortedTop) {
                    $topService = [
                        'name' => $services->get($sortedTop->service_id)?->name ?? 'Layanan',
                        'average_rating' => round((float) $sortedTop->avg_rating, 2),
                        'feedback_count' => (int) $sortedTop->feedback_count,
                    ];
                }

                $attentionCandidate = $serviceFeedbackStats
                    ->where('avg_rating', '<', 3.0)
                    ->sortBy('avg_rating')
                    ->first();

                if ($attentionCandidate) {
                    $attentionService = [
                        'name' => $services->get($attentionCandidate->service_id)?->name ?? 'Layanan',
                        'average_rating' => round((float) $attentionCandidate->avg_rating, 2),
                        'feedback_count' => (int) $attentionCandidate->feedback_count,
                    ];
                }
            }
        }

        return [
            'average_rating' => $avgRating,
            'total_feedback' => $totalFeedback,
            'distribution' => $distribution,
            'top_service' => $topService,
            'attention_service' => $attentionService,
        ];
    }

    /**
     * @return array{
     *     total_visits: int,
     *     total_appointments: int,
     *     total_activity: int,
     *     average_rating: ?float,
     *     feedback_count: int,
     *     distribution: array{1: int, 2: int, 3: int, 4: int, 5: int},
     * }
     */
    private function calculateStaffInsight(User $user, Carbon $startUtc, Carbon $endUtc): array
    {
        $directVisitsCount = $this->visitQuery($user)
            ->whereNull('appointment_id')
            ->whereBetween('arrived_at', [$startUtc, $endUtc])
            ->count();

        $appointmentsCount = $this->appointmentQuery($user)
            ->whereBetween('scheduled_at', [$startUtc, $endUtc])
            ->count();

        $feedback = $this->feedbackQuery($user)
            ->whereBetween('submitted_at', [$startUtc, $endUtc])
            ->get(['rating']);

        $feedbackCount = $feedback->count();
        $avgRating = $feedbackCount > 0 ? round((float) $feedback->avg('rating'), 2) : null;

        return [
            'total_visits' => $directVisitsCount,
            'total_appointments' => $appointmentsCount,
            'total_activity' => $directVisitsCount + $appointmentsCount,
            'average_rating' => $avgRating,
            'feedback_count' => $feedbackCount,
            'distribution' => [
                1 => $feedback->where('rating', 1)->count(),
                2 => $feedback->where('rating', 2)->count(),
                3 => $feedback->where('rating', 3)->count(),
                4 => $feedback->where('rating', 4)->count(),
                5 => $feedback->where('rating', 5)->count(),
            ],
        ];
    }

    private function formatPeriodLabel(Carbon $startDate, Carbon $endDate): string
    {
        if ($startDate->isSameDay($endDate)) {
            return $startDate->locale('id')->isoFormat('D MMMM Y');
        }

        if ($startDate->isSameMonth($endDate) && $startDate->isSameYear($endDate)) {
            return $startDate->locale('id')->isoFormat('D').' - '.$endDate->locale('id')->isoFormat('D MMMM Y');
        }

        if ($startDate->isSameYear($endDate)) {
            return $startDate->locale('id')->isoFormat('D MMMM').' - '.$endDate->locale('id')->isoFormat('D MMMM Y');
        }

        return $startDate->locale('id')->isoFormat('D MMMM Y').' - '.$endDate->locale('id')->isoFormat('D MMMM Y');
    }
}
