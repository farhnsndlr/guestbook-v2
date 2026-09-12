<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class FeedbackManagementService
{
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $feedback = $this->query($filters)
            ->with($this->relations())
            ->orderBy($this->sortBy($filters), $this->sortDirection($filters))
            ->paginate($perPage)
            ->withQueryString();

        $feedback->getCollection()->each(function (Feedback $item): void {
            $parent = $item->visit ?? $item->appointment;
            $item->setAttribute('activity', [
                'type' => $item->visit !== null ? 'Kunjungan Langsung' : ($item->appointment !== null ? 'Janji Temu' : '—'),
                'visitor' => $parent?->visitor,
                'service' => $parent?->service,
                'staff' => $parent?->staff,
                'date' => $item->submitted_at,
            ]);
        });

        return $feedback;
    }

    /** @return SupportCollection<int, Feedback> */
    public function exportRows(array $filters): SupportCollection
    {
        return $this->query($filters)->with($this->relations(true))->orderBy('submitted_at')->get();
    }

    /** @return array{summary: array{total: int, average_rating: float, services: int, staff: int}, services: array<int, array{id: string, name: string, feedback_count: int, average_rating: float}>, staff: array<int, array{id: string, name: string, service_name: string, feedback_count: int, average_rating: float}>, ratings: array<int, int>} */
    public function dashboard(array $filters): array
    {
        $feedback = $this->query($filters)->with($this->relations())->get();
        $serviceRows = $feedback->groupBy(fn (Feedback $item) => ($item->visit ?? $item->appointment)?->service?->id)->filter(fn (SupportCollection $items, ?string $id) => $id !== null)->map(function (SupportCollection $items, string $id): array {
            $parent = $items->first()->visit ?? $items->first()->appointment;

            return ['id' => $id, 'name' => $parent?->service?->name ?? '—', 'feedback_count' => $items->count(), 'average_rating' => round((float) $items->avg('rating'), 1)];
        })->sortByDesc('average_rating')->values()->all();
        $staffRows = $feedback->groupBy(fn (Feedback $item) => ($item->visit ?? $item->appointment)?->staff?->id)->filter(fn (SupportCollection $items, ?string $id) => $id !== null)->map(function (SupportCollection $items, string $id): array {
            $parent = $items->first()->visit ?? $items->first()->appointment;
            $serviceNames = $items->map(fn (Feedback $item) => ($item->visit ?? $item->appointment)?->service?->name)->filter()->unique();

            return ['id' => $id, 'name' => $parent?->staff?->name ?? '—', 'service_name' => $serviceNames->take(2)->implode(', '), 'feedback_count' => $items->count(), 'average_rating' => round((float) $items->avg('rating'), 1)];
        })->sortByDesc('average_rating')->values()->all();

        return [
            'summary' => ['total' => $feedback->count(), 'average_rating' => round((float) $feedback->avg('rating'), 1), 'services' => count($serviceRows), 'staff' => count($staffRows)],
            'services' => $serviceRows,
            'staff' => $staffRows,
            'ratings' => collect(range(1, 5))->mapWithKeys(fn (int $rating) => [$rating => $feedback->where('rating', $rating)->count()])->all(),
        ];
    }

    /** @return array{total: int, average_rating: float, services: int, staff: int} */
    public function summary(array $filters): array
    {
        return $this->dashboard($filters)['summary'];
    }

    private function query(array $filters): Builder
    {
        $query = Feedback::query();
        if (isset($filters['scope_staff_id'])) {
            $filters['scope_staff_id'] === 'none'
                ? $query->whereRaw('1 = 0')
                : $this->whereParent($query, 'staff_id', $filters['scope_staff_id']);
        }

        if (! empty($filters['service_id'])) {
            $this->whereParent($query, 'service_id', $filters['service_id']);
        }
        if (! empty($filters['staff_id'])) {
            $this->whereParent($query, 'staff_id', $filters['staff_id']);
        }
        if (! empty($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        [$start, $end] = $this->period($filters);

        return $query
            ->when($start, fn (Builder $builder) => $builder->where('submitted_at', '>=', $start->startOfDay()))
            ->when($end, fn (Builder $builder) => $builder->where('submitted_at', '<=', $end->endOfDay()));
    }

    private function whereParent(Builder $query, string $column, string $value): void
    {
        $query->where(fn (Builder $parent) => $parent
            ->whereHas('visit', fn (Builder $visit) => $visit->where($column, $value))
            ->orWhereHas('appointment', fn (Builder $appointment) => $appointment->where($column, $value)));
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function period(array $filters): array
    {
        $now = now('Asia/Jakarta');

        return match ($filters['period'] ?? 'all') {
            'today' => [$now->copy(), $now->copy()],
            '7_days' => [$now->copy()->subDays(6), $now->copy()],
            '30_days' => [$now->copy()->subDays(29), $now->copy()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'custom' => [Carbon::parse($filters['start_date'], 'Asia/Jakarta'), Carbon::parse($filters['end_date'], 'Asia/Jakarta')],
            default => [null, null],
        };
    }

    /** @return array<int, string> */
    private function relations(bool $export = false): array
    {
        $visitorColumns = $export ? 'id,name,institution_name' : 'id,name,institution_name';

        return [
            "visit.visitor:{$visitorColumns}", 'visit.staff:id,name', 'visit.service:id,name',
            "appointment.visitor:{$visitorColumns}", 'appointment.staff:id,name', 'appointment.service:id,name',
        ];
    }

    private function sortBy(array $filters): string
    {
        return in_array($filters['sort_by'] ?? null, ['submitted_at', 'rating', 'created_at'], true) ? $filters['sort_by'] : 'submitted_at';
    }

    private function sortDirection(array $filters): string
    {
        return strtolower($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
    }

    /** @throws \InvalidArgumentException */
    public function submit(Visit $visit, int $rating, ?string $comment, mixed $user = null): Feedback
    {
        try {
            return DB::transaction(function () use ($visit, $rating, $comment, $user) {
                $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
                if ($lockedVisit->visit_status !== 'Completed') {
                    throw new \InvalidArgumentException('Feedback hanya dapat diberikan untuk kunjungan yang telah selesai.');
                }
                if ($lockedVisit->feedback()->exists()) {
                    throw new \InvalidArgumentException('Feedback untuk kunjungan ini sudah diberikan sebelumnya.');
                }
                if ($user instanceof User && $user->hasRole('Registered Visitor') && $lockedVisit->visitor?->user_id !== $user->id) {
                    throw new \InvalidArgumentException('Anda hanya dapat memberikan feedback untuk kunjungan Anda sendiri.');
                }

                return Feedback::create(['visit_id' => $lockedVisit->id, 'rating' => $rating, 'comment' => $comment ? trim($comment) : null, 'submitted_at' => now()]);
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw new \InvalidArgumentException('Feedback untuk kunjungan ini sudah diberikan sebelumnya.', previous: $exception);
            }
            throw $exception;
        }
    }

    /** @throws \InvalidArgumentException */
    public function submitAppointment(Appointment $appointment, int $rating, ?string $comment, mixed $user = null): Feedback
    {
        try {
            return DB::transaction(function () use ($appointment, $rating, $comment, $user) {
                $lockedAppointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
                if ($lockedAppointment->status !== 'Completed') {
                    throw new \InvalidArgumentException('Feedback hanya dapat diberikan untuk janji temu yang telah selesai.');
                }
                if ($lockedAppointment->feedback()->exists()) {
                    throw new \InvalidArgumentException('Feedback sudah pernah diberikan untuk janji temu ini.');
                }
                if ($user instanceof User && $user->hasRole('Registered Visitor') && $lockedAppointment->visitor?->user_id !== $user->id) {
                    throw new \InvalidArgumentException('Anda hanya dapat memberikan feedback untuk janji temu Anda sendiri.');
                }

                return Feedback::create(['appointment_id' => $lockedAppointment->id, 'visit_id' => null, 'rating' => $rating, 'comment' => $comment ? trim($comment) : null, 'submitted_at' => now()]);
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw new \InvalidArgumentException('Feedback sudah pernah diberikan untuk janji temu ini.', previous: $exception);
            }
            throw $exception;
        }
    }

    public function submitPublic(Visit $visit, int $rating, ?string $comment): Feedback
    {
        return $this->submit($visit, $rating, $comment);
    }

    public function findByToken(string $token): ?Visit
    {
        return trim($token) === '' ? null : Visit::where('feedback_token', trim($token))->first();
    }

    public function findAppointmentByToken(string $token): ?Appointment
    {
        return trim($token) === '' ? null : Appointment::where('feedback_token', trim($token))->first();
    }

    public function delete(Feedback $feedback): bool
    {
        return DB::transaction(fn () => (bool) $feedback->delete());
    }

    public function eligibleVisits(Visitor $visitor): Collection
    {
        return Visit::query()->where('visitor_id', $visitor->id)->whereNull('appointment_id')->where('visit_status', 'Completed')->whereDoesntHave('feedback')->with(['service:id,name', 'staff:id,name'])->latest('completed_at')->get(['id', 'service_id', 'staff_id', 'completed_at', 'visit_status']);
    }

    public function eligibleAppointments(Visitor $visitor): Collection
    {
        return Appointment::query()->where('visitor_id', $visitor->id)->where('status', 'Completed')->whereDoesntHave('feedback')->with(['service:id,name', 'staff:id,name'])->latest('completed_at')->get(['id', 'service_id', 'staff_id', 'completed_at', 'status']);
    }
}
