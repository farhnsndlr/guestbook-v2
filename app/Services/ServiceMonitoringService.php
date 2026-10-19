<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Visit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ServiceMonitoringService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * @param  array<string, mixed>  $filters
     * @return array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string}
     */
    public function normalizeFilters(array $filters): array
    {
        $today = Carbon::today(self::TIMEZONE);

        return [
            'start_date' => $filters['start_date'] ?? $today->toDateString(),
            'end_date' => $filters['end_date'] ?? $today->toDateString(),
            'service_id' => $filters['service_id'] ?? null,
            'team_id' => $filters['team_id'] ?? null,
            ...(! empty($filters['issued_team_id']) ? ['issued_team_id' => $filters['issued_team_id']] : []),
            'activity_type' => $filters['activity_type'] ?? null,
            'status' => $filters['status'] ?? null,
            'search' => $filters['search'] ?? '',
            'sort' => $filters['sort'] ?? 'activity_desc',
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function performance(array $filters, int $perPage = 10): LengthAwarePaginator
    {
        return $this->performanceQuery($filters)->paginate($perPage)->withQueryString()->through(fn (Service $service) => $this->serviceData($service));
    }

    /**
     * @param  array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function performanceForExport(array $filters): Collection
    {
        return $this->performanceQuery($filters)->get()->map(fn (Service $service) => $this->serviceData($service));
    }

    /**
     * @param  array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string}  $filters
     * @return array<string, array{count: int, services: Collection<int, array<string, mixed>>}>
     */
    public function evaluationSummary(array $filters): array
    {
        $services = $this->performanceForExport($filters)->map(fn (array $service) => [
            ...$service,
            'evaluation_reason' => $this->evaluationReason($service),
        ]);
        $groups = collect(['attention', 'insufficient_data', 'good', 'no_data'])->mapWithKeys(function (string $status) use ($services): array {
            $matching = $services->where('evaluation', $status)->values();

            if ($status === 'attention') {
                $matching = $matching->sortBy([
                    ['rating_average', 'asc'],
                    ['total_activity', 'desc'],
                    ['feedback_count', 'desc'],
                ])->values();
            }

            return [$status => ['count' => $matching->count(), 'services' => $matching]];
        });

        return $groups->all();
    }

    /**
     * @param  array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function activityDetailsForExport(array $filters): Collection
    {
        return $this->activityDetails($filters);
    }

    /** @param array<string, mixed> $filters */
    private function paginatedActivityDetails(array $filters): LengthAwarePaginator
    {
        $visits = $this->activityQuery(Visit::query(), $filters)
            ->selectRaw("id, arrived_at as activity_date, 'visit' as type");
        $appointments = $this->activityQuery(Appointment::query(), $filters)
            ->selectRaw("id, scheduled_at as activity_date, 'appointment' as type");
        $page = DB::query()->fromSub($visits->toBase()->unionAll($appointments->toBase()), 'activities')
            ->orderBy('activity_date')->orderBy('id')->orderBy('type')
            ->paginate(5)->withQueryString();
        $details = $page->isEmpty() ? collect() : $this->activityDetails($filters, $page->getCollection())
            ->keyBy(fn (array $activity): string => $activity['type'].':'.$activity['id']);

        return $page->through(fn (object $activity): array => $details->get($activity->type.':'.$activity->id));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, object>|null  $keys
     * @return Collection<int, array<string, mixed>>
     */
    private function activityDetails(array $filters, ?Collection $keys = null): Collection
    {
        [$start, $end] = $this->bounds($filters);
        $serviceIds = $this->filteredServiceIds($filters);
        $visits = $this->activityQuery(Visit::query(), $filters)
            ->when($keys !== null, fn (Builder $query) => $query->whereKey($keys->where('type', 'visit')->pluck('id')))
            ->whereNull('appointment_id')
            ->whereIn('service_id', $serviceIds)
            ->whereBetween('arrived_at', [$start, $end])
            ->with(['service:id,name', 'visitor:id,name', 'staff:id,name', 'team:id,name', 'feedback:id,visit_id,rating', 'resultRecorder:id,name'])
            ->get()
            ->map(fn (Visit $visit): array => [
                'id' => $visit->id,
                'team' => $this->teamLabel($visit),
                'assignment_status' => $this->assignmentStatus($visit),
                'rating' => $visit->feedback?->rating,
                'date' => $visit->arrived_at->timezone(self::TIMEZONE)->toDateString(),
                'type' => 'visit',
                'service' => $visit->service?->name ?? '-',
                'status' => (string) $visit->visit_status,
                'visitor' => $visit->visitor?->name ?? '-',
                'staff' => $visit->staff?->name ?? '-',
                'purpose' => $visit->notes,
                'meeting_result' => $visit->meeting_result,
                'follow_up' => $visit->follow_up,
                'follow_up_status' => $visit->follow_up_status,
                'result_recorded_at' => $visit->result_recorded_at,
                'result_recorder' => $visit->resultRecorder?->name,
            ]);
        $appointments = $this->activityQuery(Appointment::query(), $filters)
            ->when($keys !== null, fn (Builder $query) => $query->whereKey($keys->where('type', 'appointment')->pluck('id')))
            ->whereIn('service_id', $serviceIds)
            ->whereBetween('scheduled_at', [$start, $end])
            ->with(['service:id,name', 'visitor:id,name', 'staff:id,name', 'team:id,name', 'feedback:id,appointment_id,rating', 'resultRecorder:id,name'])
            ->get()
            ->map(fn (Appointment $appointment): array => [
                'id' => $appointment->id,
                'team' => $this->teamLabel($appointment),
                'assignment_status' => $this->assignmentStatus($appointment),
                'rating' => $appointment->feedback?->rating,
                'date' => $appointment->scheduled_at->timezone(self::TIMEZONE)->toDateString(),
                'type' => 'appointment',
                'service' => $appointment->service?->name ?? '-',
                'status' => (string) $appointment->status,
                'visitor' => $appointment->visitor?->name ?? '-',
                'staff' => $appointment->staff?->name ?? '-',
                'purpose' => $appointment->purpose,
                'meeting_result' => $appointment->meeting_result,
                'follow_up' => $appointment->follow_up,
                'follow_up_status' => $appointment->follow_up_status,
                'result_recorded_at' => $appointment->result_recorded_at,
                'result_recorder' => $appointment->resultRecorder?->name,
            ]);

        $appointmentIds = $appointments->pluck('id');
        $appointmentRatings = Feedback::query()
            ->where(fn (Builder $query) => $query->whereIn('appointment_id', $appointmentIds)
                ->orWhereHas('visit', fn (Builder $visit) => $visit->whereIn('appointment_id', $appointmentIds)))
            ->with('visit:id,appointment_id')
            ->get(['id', 'visit_id', 'appointment_id', 'rating'])
            ->groupBy(fn (Feedback $feedback): ?string => $feedback->appointment_id ?? $feedback->visit?->appointment_id)
            ->map(fn (Collection $feedback): float => round((float) $feedback->avg('rating'), 2));
        $appointments = $appointments->map(fn (array $activity): array => [
            ...$activity,
            'rating' => $appointmentRatings->get($activity['id']),
        ]);

        return $visits->concat($appointments)->sortBy('date')->values();
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function summary(array $filters): array
    {
        $visits = $this->activityQuery(Visit::query(), $filters);
        $appointmentQuery = $this->activityQuery(Appointment::query(), $filters);
        $directVisits = (clone $visits)->count();
        $appointments = (clone $appointmentQuery)->count();
        $activeServices = $visits->pluck('service_id')->concat($appointmentQuery->pluck('service_id'))->unique()->count();

        $lifecycle = $this->performanceForExport($filters);

        return [
            ...collect(['registrations', 'official_tickets', 'waiting_pic', 'waiting_service', 'in_service', 'finished', 'cancelled'])
                ->mapWithKeys(fn (string $metric): array => [$metric => $lifecycle->sum($metric)])->all(),
            'total_activity' => $directVisits + $appointments,
            'direct_visits' => $directVisits,
            'appointments' => $appointments,
            'active_services' => $activeServices,
            ...$this->feedbackSummary($filters),
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function visualizations(array $filters): array
    {
        $services = $this->performanceForExport($filters);

        $popularServices = $services->where('total_activity', '>', 0)->sortByDesc('total_activity')->values();

        $ratingServices = $services->sortBy([
            ['rating_average', 'desc'],
            ['feedback_count', 'desc'],
            ['name', 'asc'],
        ])->sortBy(fn (array $service): int => $service['feedback_count'] === 0 ? 1 : 0)->values()->map(fn (array $service) => [
            'id' => $service['id'],
            'name' => $service['name'],
            'rating_average' => $service['rating_average'],
            'feedback_count' => $service['feedback_count'],
            'has_limited_data' => $service['feedback_count'] > 0 && $service['feedback_count'] < 3,
        ]);
        $ratedServices = $ratingServices->where('feedback_count', '>', 0)->values();
        $unratedServicesCount = $ratingServices->where('feedback_count', 0)->count();
        $highestRated = $ratedServices->first();
        $lowestRated = $ratedServices->last();
        $mostPopular = $popularServices->first();
        $insights = collect();

        if ($mostPopular) {
            $insights->push(['type' => 'activity', 'message' => "{$mostPopular['name']} menjadi layanan dengan aktivitas tertinggi ({$mostPopular['total_activity']} aktivitas)."]);
        }
        if ($highestRated) {
            $insights->push(['type' => 'feedback', 'message' => "{$highestRated['name']} memiliki rating tertinggi ({$highestRated['rating_average']} dari {$highestRated['feedback_count']} feedback)."]);
        }
        if ($lowestRated && $ratedServices->count() > 1) {
            $insights->push(['type' => 'warning', 'message' => "{$lowestRated['name']} memiliki rating terendah ({$lowestRated['rating_average']} dari {$lowestRated['feedback_count']} feedback)."]);
        }
        if ($unratedServicesCount > 0) {
            $insights->push(['type' => 'feedback', 'message' => "{$unratedServicesCount} layanan belum memiliki feedback dari pengunjung."]);
        }

        $directVisits = $services->sum('direct_visits');
        $appointments = $services->sum('appointments');
        if ($directVisits + $appointments > 0) {
            $dominantType = $directVisits >= $appointments ? 'kunjungan langsung' : 'janji temu';
            $difference = abs($directVisits - $appointments);
            $insights->push(['type' => 'activity', 'message' => "Aktivitas didominasi {$dominantType}, dengan selisih {$difference} aktivitas."]);
        }

        return [
            'activityServices' => $popularServices->map(fn (array $service) => [
                'id' => $service['id'], 'name' => $service['name'], 'direct_visits' => $service['direct_visits'],
                'appointments' => $service['appointments'], 'total_activity' => $service['total_activity'],
            ]),
            'ratedServices' => $ratedServices,
            'unratedServicesCount' => $unratedServicesCount,
            'mostPopularService' => $mostPopular ? [
                'id' => $mostPopular['id'], 'name' => $mostPopular['name'], 'direct_visits' => $mostPopular['direct_visits'],
                'appointments' => $mostPopular['appointments'], 'total_activity' => $mostPopular['total_activity'],
            ] : null,
            'lowestRatedService' => $lowestRated,
            'insights' => $insights->take(4)->values(),
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function trend(array $filters): array
    {
        [$start, $end] = $this->bounds($filters);
        $days = (int) Carbon::parse($filters['start_date'])->diffInDays(Carbon::parse($filters['end_date'])) + 1;
        $grouping = $days === 1 ? 'hour' : ($days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month'));
        $driver = DB::connection()->getDriverName();
        $dateExpression = $driver === 'sqlite'
            ? "strftime('%%Y-%%m-%%d', %s, '+7 hours')"
            : 'DATE(DATE_ADD(%s, INTERVAL 7 HOUR))';
        $hourExpression = $driver === 'sqlite'
            ? "strftime('%%H', %s, '+7 hours')"
            : 'HOUR(DATE_ADD(%s, INTERVAL 7 HOUR))';
        $aggregate = function (Builder $query, string $column) use ($start, $end, $dateExpression, $hourExpression, $grouping): Collection {
            $expression = sprintf($grouping === 'hour' ? $hourExpression : $dateExpression, $column);

            return $query->whereBetween($column, [$start, $end])
                ->selectRaw("{$expression} as activity_bucket, count(*) as total")
                ->groupByRaw($expression)
                ->pluck('total', 'activity_bucket');
        };
        $visits = $aggregate($this->activityQuery(Visit::query(), $filters), 'arrived_at');
        $appointments = $aggregate($this->activityQuery(Appointment::query(), $filters), 'scheduled_at');

        if ($grouping === 'hour') {
            $buckets = collect(range(0, 23))->map(fn (int $hour): array => [
                'label' => sprintf('%02d.00', $hour),
                'direct_visits' => (int) ($visits[sprintf('%02d', $hour)] ?? $visits[$hour] ?? 0),
                'appointments' => (int) ($appointments[sprintf('%02d', $hour)] ?? $appointments[$hour] ?? 0),
            ])->all();

            return ['grouping' => $grouping, 'items' => $buckets];
        }

        $buckets = [];
        foreach (Carbon::parse($filters['start_date'])->toPeriod(Carbon::parse($filters['end_date'])) as $date) {
            $key = match ($grouping) {
                'week' => $date->copy()->startOfWeek()->toDateString(),
                'month' => $date->format('Y-m'),
                default => $date->toDateString(),
            };
            $buckets[$key] ??= ['label' => $grouping === 'month' ? $date->locale('id')->isoFormat('MMM Y') : $date->locale('id')->isoFormat('D MMM'), 'direct_visits' => 0, 'appointments' => 0];
            $day = $date->toDateString();
            $buckets[$key]['direct_visits'] += (int) ($visits[$day] ?? 0);
            $buckets[$key]['appointments'] += (int) ($appointments[$day] ?? 0);
        }

        return ['grouping' => $grouping, 'items' => array_values($buckets)];
    }

    /** @return array{average_rating: ?float, feedback_count: int, rating_distribution: array<int, int>} */
    private function feedbackSummary(array $filters): array
    {
        $query = $this->feedbackQuery($filters);
        $aggregate = (clone $query)->selectRaw('count(*) as feedback_count, avg(rating) as average_rating')->first();
        $distribution = (clone $query)->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');

        return [
            'average_rating' => $aggregate?->average_rating === null ? null : round((float) $aggregate->average_rating, 2),
            'feedback_count' => (int) ($aggregate?->feedback_count ?? 0),
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(fn (int $rating) => [$rating => (int) ($distribution[$rating] ?? 0)])->all(),
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function detail(Service $service, array $filters): array
    {
        $filters['service_id'] = $service->id;
        $feedback = $this->feedbackSummary($filters);
        $activities = $this->paginatedActivityDetails($filters);
        $performance = $this->performanceForExport($filters)->first() ?? [];
        $teams = $performance['teams'] ?? [];
        $daily = collect(Carbon::parse($filters['start_date'], self::TIMEZONE)->toPeriod(Carbon::parse($filters['end_date'], self::TIMEZONE)))->mapWithKeys(fn (Carbon $date) => [$date->toDateString() => ['date' => $date->toDateString(), 'direct_visits' => 0, 'appointments' => 0, 'total' => 0]]);
        $this->addTrend($daily, $this->activityQuery(Visit::query(), $filters), 'arrived_at', 'direct_visits');
        $this->addTrend($daily, $this->activityQuery(Appointment::query(), $filters), 'scheduled_at', 'appointments');

        return [
            ...collect($performance)->only(['registrations', 'official_tickets', 'waiting_pic', 'waiting_service', 'in_service', 'finished', 'cancelled'])->all(),
            'id' => $service->id,
            'name' => $service->name,
            'code' => $service->code,
            'direct_visits' => $daily->sum('direct_visits'),
            'appointments' => $daily->sum('appointments'),
            'total_activity' => $daily->sum('total'),
            'rating_average' => $feedback['average_rating'],
            'feedback_count' => $feedback['feedback_count'],
            'rating_distribution' => $feedback['rating_distribution'],
            'staff' => $service->staff()->get(['staff.id', 'staff.name'])->map->only(['id', 'name'])->values(),
            'trend' => $daily->values(),
            'teams' => $teams,
            'activities' => $activities,
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    private function performanceQuery(array $filters): Builder
    {
        $query = Service::query()
            ->when($filters['service_id'], fn (Builder $query, string $id) => $query->whereKey($id))
            ->search($filters['search'])
            ->with([
                'staff:id,name',
                'visits' => fn (HasMany $query) => $this->activityQuery($query->getQuery(), $filters)
                    ->select(['service_id', 'team_id'])->selectRaw('CASE WHEN staff_id IS NULL THEN 1 ELSE 0 END AS is_unassigned')->distinct()->with('team:id,name'),
                'appointments' => fn (HasMany $query) => $this->activityQuery($query->getQuery(), $filters)
                    ->select(['service_id', 'team_id'])->selectRaw('CASE WHEN staff_id IS NULL THEN 1 ELSE 0 END AS is_unassigned')->distinct()->with('team:id,name'),
            ])
            ->withCount([
                'visits as registrations_count' => fn (Builder $query) => $this->activityQuery($query, $filters),
                'visits as official_tickets_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->whereNotNull('ticket_number'),
                'visits as waiting_pic_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->whereNull('staff_id')->whereIn('visit_status', ['Created', 'Verified', 'Waiting', 'Checked-in']),
                'visits as waiting_service_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->whereNotNull('staff_id')->whereIn('visit_status', ['Created', 'Verified', 'Waiting', 'Checked-in']),
                'visits as in_service_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->where('visit_status', 'In Service'),
                'visits as finished_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->where('visit_status', 'Completed'),
                'visits as cancelled_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->where('visit_status', 'Cancelled'),
                'visits as direct_visits_count' => fn (Builder $query) => $this->activityQuery($query, $filters),
                'appointments as official_appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->whereNotNull('ticket_number'),
                'appointments as waiting_pic_appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->whereNull('staff_id')->whereIn('status', ['Pending', 'Approved', 'Rescheduled']),
                'appointments as waiting_service_appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->whereNotNull('staff_id')->whereIn('status', ['Pending', 'Approved', 'Rescheduled']),
                'appointments as in_service_appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->where('status', 'In Progress'),
                'appointments as appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters),
                'visits as completed_visits_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->where('visit_status', VisitStatus::COMPLETED->value),
                'appointments as completed_appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters)->where('status', AppointmentStatus::COMPLETED->value),
                'appointments as cancelled_appointments_count' => fn (Builder $query) => $this->activityQuery($query, $filters, false)->whereIn('status', [AppointmentStatus::CANCELLED->value, AppointmentStatus::REJECTED->value]),
            ])
            ->addSelect([
                'feedback_count' => $this->feedbackQuery($filters, true)->selectRaw('count(*)'),
                'rating_average' => $this->feedbackQuery($filters, true)->selectRaw('avg(rating)'),
            ]);

        $this->sort($query, $filters['sort']);

        return $query;
    }

    /**
     * Cancelled and rejected appointments are not service activities. Other
     * statuses count on scheduled_at; direct visits count on arrived_at.
     */
    private function countedAppointments(Builder $query): Builder
    {
        return $query->whereNotIn('status', [
            AppointmentStatus::CANCELLED->value,
            AppointmentStatus::REJECTED->value,
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function activityQuery(Builder $query, array $filters, bool $counted = true): Builder
    {
        $isVisit = $query->getModel() instanceof Visit;
        $type = $isVisit ? 'visit' : 'appointment';
        $query->whereBetween($isVisit ? 'arrived_at' : 'scheduled_at', $this->bounds($filters))
            ->whereIn('service_id', Service::query()->select('id')
                ->when($filters['service_id'], fn (Builder $service, string $id) => $service->whereKey($id))
                ->search($filters['search']));

        if ($isVisit) {
            $query->whereNull('appointment_id');
        } elseif ($counted && empty($filters['status'])) {
            $this->countedAppointments($query);
        }
        if (! empty($filters['activity_type']) && $filters['activity_type'] !== $type) {
            $query->whereRaw('1 = 0');
        }
        if (! empty($filters['status'])) {
            $query->where($isVisit ? 'visit_status' : 'status', $filters['status']);
        }
        if (! empty($filters['issued_team_id'])) {
            $query->where('issued_team_id', $filters['issued_team_id']);
        }
        match ($filters['team_id'] ?? null) {
            null => null,
            'unassigned' => $query->whereNull('staff_id'),
            'legacy' => $query->whereNotNull('staff_id')->whereNull('team_id'),
            default => $query->where('team_id', $filters['team_id']),
        };

        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function feedbackQuery(array $filters, bool $correlated = false): Builder
    {
        $scope = function (Builder $query) use ($filters, $correlated): Builder {
            $this->activityQuery($query, $filters);
            if ($correlated) {
                $query->whereColumn($query->getModel()->qualifyColumn('service_id'), 'services.id');
            }

            return $query;
        };

        return Feedback::query()->where(fn (Builder $query) => $query
            ->whereHas('visit', $scope)
            ->orWhereHas('appointment', $scope)
            ->orWhereHas('visit.appointment', $scope));
    }

    private function assignmentStatus(Visit|Appointment $activity): string
    {
        $isUnassigned = $activity->getAttributes()['is_unassigned'] ?? ($activity->staff_id === null);

        return $isUnassigned ? 'unassigned' : ($activity->team_id === null ? 'legacy' : 'assigned');
    }

    private function teamLabel(Visit|Appointment $activity): string
    {
        return match ($this->assignmentStatus($activity)) {
            'unassigned' => 'Belum ditugaskan',
            'legacy' => 'Legacy',
            default => $activity->team?->name ?? 'Legacy',
        };
    }

    private function bounds(array $filters): array
    {
        return [Carbon::parse($filters['start_date'], self::TIMEZONE)->startOfDay()->utc(), Carbon::parse($filters['end_date'], self::TIMEZONE)->endOfDay()->utc()];
    }

    /** @return Collection<int, string> */
    private function filteredServiceIds(array $filters): Collection
    {
        return Service::query()
            ->when($filters['service_id'], fn (Builder $query, string $id) => $query->whereKey($id))
            ->search($filters['search'])
            ->pluck('id');
    }

    private function sort(Builder $query, string $sort): void
    {
        match ($sort) {
            'activity_asc' => $query->orderByRaw('(direct_visits_count + appointments_count) asc')->orderBy('name'),
            'rating_desc' => $query->orderByDesc('rating_average')->orderBy('name'),
            'rating_asc' => $query->orderByRaw('rating_average is null')->orderBy('rating_average')->orderBy('name'),
            'name_asc' => $query->orderBy('name'),
            default => $query->orderByRaw('(direct_visits_count + appointments_count) desc')->orderBy('name'),
        };
    }

    private function serviceData(Service $service): array
    {
        $activity = $service->direct_visits_count + $service->appointments_count;
        $feedbackCount = $service->feedback_count;
        $rating = $service->rating_average === null ? null : round((float) $service->rating_average, 2);
        $evaluation = $activity === 0 && $feedbackCount === 0 ? 'no_data' : ($feedbackCount === 0 ? 'insufficient_data' : ($rating < 3 ? 'attention' : 'good'));

        $metrics = [];
        foreach (['registrations', 'official_tickets', 'waiting_pic', 'waiting_service', 'in_service', 'finished', 'cancelled'] as $metric) {
            $metrics[$metric] = (int) ($service->getAttribute($metric.'_count') ?? 0);
        }

        $metrics['official_tickets'] += (int) $service->official_appointments_count;
        $metrics['waiting_pic'] += (int) $service->waiting_pic_appointments_count;
        $metrics['waiting_service'] += (int) $service->waiting_service_appointments_count;
        $metrics['in_service'] += (int) $service->in_service_appointments_count;
        $metrics['finished'] += (int) $service->completed_appointments_count;
        $metrics['cancelled'] += (int) $service->cancelled_appointments_count;

        return [
            ...$metrics,
            'id' => $service->id, 'code' => $service->code, 'name' => $service->name,
            'direct_visits' => $service->direct_visits_count, 'appointments' => $service->appointments_count,
            'total_activity' => $activity, 'completed' => $service->completed_visits_count + $service->completed_appointments_count,
            'cancelled_or_rejected' => $service->cancelled_appointments_count, 'rating_average' => $rating,
            'feedback_count' => $feedbackCount, 'evaluation' => $evaluation,
            'staff' => $service->staff->map->only(['id', 'name'])->values(),
            'teams' => $service->visits->concat($service->appointments)->map(fn (Visit|Appointment $activity): string => $this->teamLabel($activity))->unique()->sort()->values()->all(),
        ];
    }

    /** @param array<string, mixed> $service */
    private function evaluationReason(array $service): string
    {
        return match ($service['evaluation']) {
            'attention' => 'Rating rata-rata layanan berada di bawah standar evaluasi.',
            'insufficient_data' => 'Aktivitas tersedia, tetapi belum terdapat feedback untuk evaluasi rating.',
            'good' => 'Data aktivitas dan rating layanan menunjukkan performa yang baik.',
            default => 'Belum terdapat aktivitas layanan pada periode yang dipilih.',
        };
    }

    private function addTrend(Collection $daily, Builder $query, string $field, string $key): void
    {
        $expression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m-%d', {$field}, '+7 hours')"
            : "DATE(DATE_ADD({$field}, INTERVAL 7 HOUR))";
        $counts = $query->selectRaw("{$expression} as activity_date, count(*) as total")
            ->groupByRaw($expression)->pluck('total', 'activity_date');

        foreach ($counts as $date => $count) {
            if ($daily->has($date)) {
                $value = $daily->get($date);
                $value[$key] = (int) $count;
                $value['total'] += (int) $count;
                $daily->put($date, $value);
            }
        }
    }
}
