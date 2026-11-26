<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HistoryService
{
    /** @param array<string, mixed> $filters */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $paginator = DB::query()->fromSub($this->query($user, $filters), 'history')
            ->orderBy('activity_at', $filters['sort_direction'] ?? 'desc')
            ->orderBy('id', $filters['sort_direction'] ?? 'desc')
            ->paginate(5)
            ->withQueryString();

        $showPublicCorrespondence = $user->hasRole(RoleName::REGISTERED_VISITOR->value);
        $paginator->setCollection($paginator->getCollection()->map(fn (object $row) => $this->present($row, $showPublicCorrespondence)));

        return $paginator;
    }

    /** @param array<string, mixed> $filters
     * @return array{total: int, visits: int, appointments: int}
     */
    public function summary(User $user, array $filters): array
    {
        $counts = DB::query()->fromSub($this->query($user, $filters), 'history')
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN type = 'visit' THEN 1 ELSE 0 END) as visits, SUM(CASE WHEN type = 'appointment' THEN 1 ELSE 0 END) as appointments")
            ->first();

        return ['total' => (int) $counts->total, 'visits' => (int) $counts->visits, 'appointments' => (int) $counts->appointments];
    }

    /** @param array<string, mixed> $filters
     * @return Collection<int, object>
     */
    public function exportRows(User $user, array $filters): Collection
    {
        $showPublicCorrespondence = $user->hasRole(RoleName::REGISTERED_VISITOR->value);

        return DB::query()->fromSub($this->query($user, $filters, true), 'history')
            ->orderBy('activity_at', $filters['sort_direction'] ?? 'desc')
            ->get()
            ->map(fn (object $row) => (object) $this->present($row, $showPublicCorrespondence));
    }

    /** @param array<string, mixed> $filters */
    private function query(User $user, array $filters, bool $export = false): Builder
    {
        [$start, $end] = $this->period($filters);
        $staffId = $this->staffScope($user);
        $visitorId = $user->hasRole(RoleName::REGISTERED_VISITOR->value) ? $user->visitor?->id : null;
        $publicCorrespondenceColumns = $visitorId === null
            ? []
            : ['visit_correspondence.status as correspondence_status', 'visit_correspondence.public_notes as correspondence_notes', 'visit_correspondence.public_response as correspondence_response'];
        $appointmentPublicCorrespondenceColumns = $visitorId === null
            ? []
            : ['appointment_correspondence.status as correspondence_status', 'appointment_correspondence.public_notes as correspondence_notes', 'appointment_correspondence.public_response as correspondence_response'];
        $columns = $export
            ? ['visitors.email as visitor_email', 'visitors.phone as visitor_phone', 'visitors.institution_name as institution_name', 'services.code as service_code']
            : [];

        $visits = DB::table('visits')
            ->join('visitors', 'visitors.id', '=', 'visits.visitor_id')
            ->join('services', 'services.id', '=', 'visits.service_id')
            ->leftJoin('staff', 'staff.id', '=', 'visits.staff_id')
            ->leftJoin('feedback', 'feedback.visit_id', '=', 'visits.id')
            ->when($visitorId !== null, fn (Builder $query) => $query->leftJoin('leadership_correspondences as visit_correspondence', 'visit_correspondence.visit_id', '=', 'visits.id'))
            ->whereNull('visits.deleted_at')
            ->select([
                'visits.id', DB::raw("'visit' as type"), DB::raw("'Kunjungan Langsung' as type_label"), 'visits.queue_number', 'visits.ticket_number',
                DB::raw('COALESCE(visits.arrived_at, visits.queue_date) as activity_at'), 'visitors.name as visitor_name',
                'services.name as service_name', 'staff.name as staff_name', 'visits.visit_status as status', 'visits.notes as purpose',
                'visits.meeting_result', 'visits.follow_up', DB::raw('NULL as scheduled_at'), DB::raw('COALESCE(visits.started_at, visits.arrived_at) as started_at'), 'visits.completed_at', 'feedback.rating', 'feedback.comment', ...$publicCorrespondenceColumns, ...$columns,
            ]);
        $this->scope($visits, $filters, $staffId, $visitorId, 'visits.queue_date', $start, $end);

        $appointments = DB::table('appointments')
            ->join('visitors', 'visitors.id', '=', 'appointments.visitor_id')
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->leftJoin('staff', 'staff.id', '=', 'appointments.staff_id')
            ->leftJoin('feedback', 'feedback.appointment_id', '=', 'appointments.id')
            ->when($visitorId !== null, fn (Builder $query) => $query->leftJoin('leadership_correspondences as appointment_correspondence', 'appointment_correspondence.appointment_id', '=', 'appointments.id'))
            ->whereNull('appointments.deleted_at')
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('visits')->whereColumn('visits.appointment_id', 'appointments.id')->whereNull('visits.deleted_at'))
            ->select([
                'appointments.id', DB::raw("'appointment' as type"), DB::raw("'Janji Temu' as type_label"), DB::raw('NULL as queue_number'), 'appointments.ticket_number', 'appointments.scheduled_at as activity_at',
                'visitors.name as visitor_name', 'services.name as service_name', 'staff.name as staff_name', 'appointments.status',
                'appointments.purpose', 'appointments.meeting_result', 'appointments.follow_up', 'appointments.scheduled_at', 'appointments.started_at', 'appointments.completed_at', 'feedback.rating', 'feedback.comment', ...$appointmentPublicCorrespondenceColumns, ...$columns,
            ]);
        $this->scope($appointments, $filters, $staffId, $visitorId, 'appointments.scheduled_at', $start, $end);

        return match ($filters['type'] ?? null) {
            'visit' => $visits,
            'appointment' => $appointments,
            default => $visits->unionAll($appointments),
        };
    }

    /** @param array<string, mixed> $filters */
    private function scope(Builder $query, array $filters, ?string $staffId, ?string $visitorId, string $dateColumn, ?CarbonInterface $start, ?CarbonInterface $end): void
    {
        $table = str_contains($dateColumn, 'visits.') ? 'visits' : 'appointments';
        if ($visitorId !== null) {
            $query->where("{$table}.visitor_id", $visitorId);
        } elseif ($staffId !== null) {
            $query->where("{$table}.staff_id", $staffId);
        } elseif (! empty($filters['staff_id'])) {
            $query->where("{$table}.staff_id", $filters['staff_id']);
        }
        if (! empty($filters['service_id'])) {
            $query->where("{$table}.service_id", $filters['service_id']);
        }
        if (! empty($filters['search'])) {
            $query->where('visitors.name', 'like', '%'.trim($filters['search']).'%');
        }
        if ($start && $end) {
            $query->whereBetween($dateColumn, [str_contains($dateColumn, 'queue_date') ? $start->toDateString() : $start->copy()->utc(), str_contains($dateColumn, 'queue_date') ? $end->toDateString() : $end->copy()->utc()]);
        }
    }

    /** @param array<string, mixed> $filters
     * @return array{CarbonInterface|null, CarbonInterface|null}
     */
    private function period(array $filters): array
    {
        $now = now('Asia/Jakarta');

        return match ($filters['period'] ?? 'all') {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            '7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'custom' => [Carbon::parse($filters['start_date'], 'Asia/Jakarta')->startOfDay(), Carbon::parse($filters['end_date'], 'Asia/Jakarta')->endOfDay()],
            default => [null, null],
        };
    }

    /** @return array<string, mixed> */
    private function present(object $row, bool $showPublicCorrespondence = false): array
    {
        $attributes = (array) $row;
        if ($showPublicCorrespondence) {
            unset($attributes['staff_name']);
            $attributes['correspondence_status'] = $row->type === 'appointment'
                ? $this->publicCorrespondenceStatus($attributes['correspondence_status'] ?? null)
                : null;
            if ($row->type !== 'appointment') {
                $attributes['correspondence_notes'] = null;
                $attributes['correspondence_response'] = null;
            }
        } else {
            unset($attributes['correspondence_status'], $attributes['correspondence_notes'], $attributes['correspondence_response']);
        }

        return [
            ...$attributes,
            'reference' => $row->ticket_number
                ?? ($row->type === 'visit'
                    ? ($row->queue_number ? 'A-'.str_pad((string) $row->queue_number, 2, '0', STR_PAD_LEFT) : strtoupper(substr($row->id, 0, 8)))
                    : 'B-'.strtoupper(substr($row->id, 0, 8))),
            'visitor' => ['name' => $row->visitor_name],
            'service' => ['name' => $row->service_name],
            ...($showPublicCorrespondence ? [] : ['staff' => $row->staff_name ? ['name' => $row->staff_name] : null]),
            'start_timing' => $this->startTiming($row),
        ];
    }

    private function publicCorrespondenceStatus(?string $status): ?string
    {
        return match ($status) {
            'Submitted' => 'Permohonan diterima',
            'Needs Revision' => 'Memerlukan informasi tambahan',
            'Rejected' => 'Tidak dapat diproses',
            'Completed' => 'Selesai',
            'Cancelled' => 'Dibatalkan',
            null => null,
            default => 'Sedang diproses',
        };
    }

    /** @return array{label: string, minutes: int}|null */
    private function startTiming(object $row): ?array
    {
        if ($row->type !== 'appointment' || ! $row->started_at || ! $row->scheduled_at) {
            return null;
        }

        $scheduledAt = Carbon::parse($row->scheduled_at);
        $startedAt = Carbon::parse($row->started_at);
        $minutes = (int) round($scheduledAt->diffInSeconds($startedAt) / 60);

        return [
            'label' => match (true) {
                $startedAt->lt($scheduledAt) => "Dimulai {$minutes} menit lebih awal",
                $startedAt->gt($scheduledAt) => "Dimulai {$minutes} menit setelah jadwal",
                default => 'Tepat waktu',
            },
            'minutes' => $minutes,
        ];
    }

    private function staffScope(User $user): ?string
    {
        $isStaff = $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

        return $isStaff ? ($user->staff?->id ?? 'none') : null;
    }
}
