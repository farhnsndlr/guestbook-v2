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
        [$start, $end] = $this->bounds($filters);
        $serviceIds = $this->filteredServiceIds($filters);
        $visits = Visit::query()
            ->whereNull('appointment_id')
            ->whereIn('service_id', $serviceIds)
            ->whereBetween('arrived_at', [$start, $end])
            ->with(['service:id,name', 'visitor:id,name', 'staff:id,name', 'resultRecorder:id,name'])
            ->get(['service_id', 'visitor_id', 'staff_id', 'arrived_at', 'visit_status', 'notes', 'meeting_result', 'follow_up', 'follow_up_status', 'result_recorded_at', 'result_recorded_by'])
            ->map(fn (Visit $visit): array => [
                'date' => $visit->arrived_at->timezone(self::TIMEZONE)->toDateString(),
                'type' => 'Kunjungan Langsung',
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
        $appointments = $this->countedAppointments(Appointment::query())
            ->whereIn('service_id', $serviceIds)
            ->whereBetween('scheduled_at', [$start, $end])
            ->with(['service:id,name', 'visitor:id,name', 'staff:id,name', 'resultRecorder:id,name'])
            ->get(['service_id', 'visitor_id', 'staff_id', 'scheduled_at', 'status', 'purpose', 'meeting_result', 'follow_up', 'follow_up_status', 'result_recorded_at', 'result_recorded_by'])
            ->map(fn (Appointment $appointment): array => [
                'date' => $appointment->scheduled_at->timezone(self::TIMEZONE)->toDateString(),
                'type' => 'Janji Temu',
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

        return $visits->concat($appointments)->sortBy('date')->values();
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function summary(array $filters): array
    {
        [$start, $end] = $this->bounds($filters);
        $service = fn (Builder $query) => $query->when($filters['service_id'], fn (Builder $query, string $id) => $query->where('service_id', $id));
        $directVisits = $service(Visit::query())->whereNull('appointment_id')->whereBetween('arrived_at', [$start, $end])->count();
        $appointments = $this->countedAppointments($service(Appointment::query()))->whereBetween('scheduled_at', [$start, $end])->count();
        $activeServices = collect([
            ...$service(Visit::query())->whereBetween('arrived_at', [$start, $end])->pluck('service_id'),
            ...$this->countedAppointments($service(Appointment::query()))->whereBetween('scheduled_at', [$start, $end])->pluck('service_id'),
        ])->unique()->count();

        return [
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
        $service = fn (Builder $query) => $query->when($filters['service_id'], fn (Builder $query, string $id) => $query->where('service_id', $id));
        $visits = $aggregate($service(Visit::query())->whereNull('appointment_id'), 'arrived_at');
        $appointments = $aggregate($this->countedAppointments($service(Appointment::query())), 'scheduled_at');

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
        [$start, $end] = $this->bounds($filters);
        $query = Feedback::query()->whereBetween('submitted_at', [$start, $end])
            ->when($filters['service_id'], fn (Builder $query, string $id) => $query->where(fn (Builder $query) => $query
                ->whereHas('visit', fn (Builder $visit) => $visit->where('service_id', $id))
                ->orWhereHas('appointment', fn (Builder $appointment) => $appointment->where('service_id', $id))));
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
        [$start, $end] = $this->bounds($filters);
        $visits = Visit::query()->where('service_id', $service->id)->whereNull('appointment_id')->whereBetween('arrived_at', [$start, $end])->get(['arrived_at']);
        $appointments = $this->countedAppointments(Appointment::query())->where('service_id', $service->id)->whereBetween('scheduled_at', [$start, $end])->get(['scheduled_at']);
        $feedback = Feedback::query()->where(fn (Builder $query) => $query->whereHas('visit', fn (Builder $query) => $query->where('service_id', $service->id)->whereBetween('arrived_at', [$start, $end]))->orWhereHas('appointment', fn (Builder $query) => $query->where('service_id', $service->id)->whereBetween('scheduled_at', [$start, $end])))->get(['rating']);
        $daily = collect(Carbon::parse($filters['start_date'], self::TIMEZONE)->toPeriod(Carbon::parse($filters['end_date'], self::TIMEZONE)))->mapWithKeys(fn (Carbon $date) => [$date->toDateString() => ['date' => $date->toDateString(), 'direct_visits' => 0, 'appointments' => 0, 'total' => 0]]);
        $this->addTrend($daily, $visits, 'arrived_at', 'direct_visits');
        $this->addTrend($daily, $appointments, 'scheduled_at', 'appointments');

        return [
            'id' => $service->id,
            'name' => $service->name,
            'code' => $service->code,
            'direct_visits' => $visits->count(),
            'appointments' => $appointments->count(),
            'total_activity' => $visits->count() + $appointments->count(),
            'rating_average' => $feedback->isEmpty() ? null : round((float) $feedback->avg('rating'), 2),
            'feedback_count' => $feedback->count(),
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(fn (int $rating) => [(string) $rating => $feedback->where('rating', $rating)->count()]),
            'staff' => $service->staff()->get(['staff.id', 'staff.name'])->map->only(['id', 'name'])->values(),
            'trend' => $daily->values(),
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    private function performanceQuery(array $filters): Builder
    {
        [$start, $end] = $this->bounds($filters);
        $query = Service::query()
            ->when($filters['service_id'], fn (Builder $query, string $id) => $query->whereKey($id))
            ->search($filters['search'])
            ->with('staff:id,name')
            ->withCount([
                'visits as direct_visits_count' => fn (Builder $query) => $query->whereNull('appointment_id')->whereBetween('arrived_at', [$start, $end]),
                'appointments as appointments_count' => fn (Builder $query) => $this->countedAppointments($query)->whereBetween('scheduled_at', [$start, $end]),
                'visits as completed_visits_count' => fn (Builder $query) => $query->where('visit_status', VisitStatus::COMPLETED->value)->whereBetween('arrived_at', [$start, $end]),
                'appointments as completed_appointments_count' => fn (Builder $query) => $query->where('status', AppointmentStatus::COMPLETED->value)->whereBetween('scheduled_at', [$start, $end]),
                'appointments as cancelled_appointments_count' => fn (Builder $query) => $query->whereIn('status', [AppointmentStatus::CANCELLED->value, AppointmentStatus::REJECTED->value])->whereBetween('scheduled_at', [$start, $end]),
            ])
            ->addSelect([
                'feedback_count' => Feedback::query()->selectRaw('count(*)')->where(fn (Builder $feedback) => $feedback->whereHas('visit', fn (Builder $visit) => $visit->whereColumn('visits.service_id', 'services.id')->whereBetween('arrived_at', [$start, $end]))->orWhereHas('appointment', fn (Builder $appointment) => $appointment->whereColumn('appointments.service_id', 'services.id')->whereBetween('scheduled_at', [$start, $end]))),
                'rating_average' => Feedback::query()->selectRaw('avg(rating)')->where(fn (Builder $feedback) => $feedback->whereHas('visit', fn (Builder $visit) => $visit->whereColumn('visits.service_id', 'services.id')->whereBetween('arrived_at', [$start, $end]))->orWhereHas('appointment', fn (Builder $appointment) => $appointment->whereColumn('appointments.service_id', 'services.id')->whereBetween('scheduled_at', [$start, $end]))),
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

        return [
            'id' => $service->id, 'code' => $service->code, 'name' => $service->name,
            'direct_visits' => $service->direct_visits_count, 'appointments' => $service->appointments_count,
            'total_activity' => $activity, 'completed' => $service->completed_visits_count + $service->completed_appointments_count,
            'cancelled_or_rejected' => $service->cancelled_appointments_count, 'rating_average' => $rating,
            'feedback_count' => $feedbackCount, 'evaluation' => $evaluation,
            'staff' => $service->staff->map->only(['id', 'name'])->values(),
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

    private function addTrend(Collection $daily, Collection $records, string $field, string $key): void
    {
        foreach ($records as $record) {
            $date = $record->{$field}->timezone(self::TIMEZONE)->toDateString();
            if ($daily->has($date)) {
                $value = $daily->get($date);
                $value[$key]++;
                $value['total']++;
                $daily->put($date, $value);
            }
        }
    }
}
