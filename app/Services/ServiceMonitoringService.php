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
            'start_date' => $filters['start_date'] ?? $today->copy()->startOfMonth()->toDateString(),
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

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function summary(array $filters): array
    {
        [$start, $end] = $this->bounds($filters);
        $service = fn (Builder $query) => $query->when($filters['service_id'], fn (Builder $query, string $id) => $query->where('service_id', $id));
        $directVisits = $service(Visit::query())->whereNull('appointment_id')->whereBetween('arrived_at', [$start, $end])->count();
        $appointments = $service(Appointment::query())->whereBetween('scheduled_at', [$start, $end])->count();
        $activeServices = collect([
            ...$service(Visit::query())->whereBetween('arrived_at', [$start, $end])->pluck('service_id'),
            ...$service(Appointment::query())->whereBetween('scheduled_at', [$start, $end])->pluck('service_id'),
        ])->unique()->count();

        return [
            'total_activity' => $directVisits + $appointments,
            'direct_visits' => $directVisits,
            'appointments' => $appointments,
            'active_services' => $activeServices,
        ];
    }

    /** @param array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string} $filters */
    public function detail(Service $service, array $filters): array
    {
        [$start, $end] = $this->bounds($filters);
        $visits = Visit::query()->where('service_id', $service->id)->whereNull('appointment_id')->whereBetween('arrived_at', [$start, $end])->get(['arrived_at']);
        $appointments = Appointment::query()->where('service_id', $service->id)->whereBetween('scheduled_at', [$start, $end])->get(['scheduled_at']);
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
                'appointments as appointments_count' => fn (Builder $query) => $query->whereBetween('scheduled_at', [$start, $end]),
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

    private function bounds(array $filters): array
    {
        return [Carbon::parse($filters['start_date'], self::TIMEZONE)->startOfDay()->utc(), Carbon::parse($filters['end_date'], self::TIMEZONE)->endOfDay()->utc()];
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
