<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class VisitManagementService
{
    public function __construct(
        protected VisitQueueService $visitQueueService,
        protected ServiceAvailabilityService $availability,
        protected MeetingAssignmentService $assignments,
        protected ?ServiceBreakService $breakService = null,
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
    }

    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Visit::query()->with(['visitor:id,name,phone', 'staff:id,name', 'team:id,code,name', 'service:id,code,name', 'appointment:id,status']);

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $query->where(function ($dateQuery) use ($filters) {
                $dateQuery->whereBetween('queue_date', [$filters['start_date'], $filters['end_date']])
                    ->orWhere(function ($createdDateQuery) use ($filters) {
                        $createdDateQuery->whereNull('queue_date')
                            ->whereDate('created_at', '>=', $filters['start_date'])
                            ->whereDate('created_at', '<=', $filters['end_date']);
                    });
            });
        } elseif (! empty($filters['date'])) {
            $query->where(function ($dateQuery) use ($filters) {
                $dateQuery->whereDate('queue_date', $filters['date'])
                    ->orWhere(function ($createdDateQuery) use ($filters) {
                        $createdDateQuery->whereNull('queue_date')
                            ->whereDate('created_at', $filters['date']);
                    });
            });
        }
        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }
        if (! empty($filters['visit_status'])) {
            $query->where('visit_status', $filters['visit_status']);
        }
        if (! empty($filters['visit_source'])) {
            $query->where('visit_source', $filters['visit_source']);
        }
        if (! empty($filters['service_id'])) {
            $query->where('service_id', $filters['service_id']);
        }
        if (! empty($filters['staff_id'])) {
            $query->where('staff_id', $filters['staff_id']);
        }
        if (($filters['assignment'] ?? null) === 'assigned') {
            $query->whereNotNull('team_id')->whereNotNull('staff_id')->whereNotNull('assigned_at');
        } elseif (($filters['assignment'] ?? null) === 'unassigned') {
            $query->where(fn (Builder $assignmentQuery) => $assignmentQuery->whereNull('team_id')->orWhereNull('staff_id')->orWhereNull('assigned_at'));
        }

        $allowedSorts = ['created_at', 'visit_status', 'visit_source', 'arrived_at'];
        $sortBy = in_array($filters['sort_by'] ?? null, $allowedSorts, true) ? $filters['sort_by'] : 'created_at';
        $sortDirection = strtolower($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortBy, $sortDirection);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function create(array $data): Visit
    {
        if ($data['visit_source'] === 'Walk-in') {
            $this->breakService->assertNotBreakTime();
            $data['staff_id'] = null;
            $data['appointment_id'] = null;
        } else {
            // Validate staff-service assignment
            $staff = Staff::with('services')->findOrFail($data['staff_id']);
            if (! $staff->is_active) {
                throw new \InvalidArgumentException('Pegawai yang dipilih tidak aktif.');
            }
            if (! $staff->services()->where('service_id', $data['service_id'])->exists()) {
                throw new \InvalidArgumentException('Pegawai tidak menangani layanan yang dipilih.');
            }

            // Validate appointment if provided
            if (! empty($data['appointment_id'])) {
                $appointment = Appointment::findOrFail($data['appointment_id']);

                if ($appointment->status !== 'Approved') {
                    throw new \InvalidArgumentException('Janji temu harus disetujui terlebih dahulu.');
                }
                if ($appointment->visitor_id !== $data['visitor_id']) {
                    throw new \InvalidArgumentException('Janji temu bukan milik pengunjung ini.');
                }
                if ($appointment->staff_id !== $data['staff_id']) {
                    throw new \InvalidArgumentException('Pegawai tidak sesuai dengan janji temu.');
                }
                if ($appointment->service_id !== $data['service_id']) {
                    throw new \InvalidArgumentException('Layanan tidak sesuai dengan janji temu.');
                }
            }
        }
        $visitDate = $data['visit_date'] ?? $this->availability->operationalDate();

        return DB::transaction(function () use ($data, $visitDate) {
            if ($data['visit_source'] === 'Walk-in') {
                $service = Service::query()->findOrFail($data['service_id']);
                $this->availability->lockTeams($service->teams()->pluck('teams.id')->all());
                if (! $this->availability->getAvailableServices($visitDate)->contains('id', $service->id)) {
                    throw new \InvalidArgumentException('Layanan kunjungan langsung saat ini tidak tersedia.');
                }
            }
            $attributes = [
                'visitor_id' => $data['visitor_id'],
                'appointment_id' => $data['appointment_id'] ?? null,
                'staff_id' => $data['staff_id'] ?? null,
                'service_id' => $data['service_id'],
                'visit_source' => $data['visit_source'],
                'visit_status' => 'Created',
                'institution_name' => $data['institution_name'] ?? null,
                'visitor_position' => $data['visitor_position'] ?? null,
                'institution_type' => $data['institution_type'] ?? null,
                'notes' => $data['notes'] ?? null,
            ];
            $visit = $data['visit_source'] === 'Walk-in'
                ? $this->visitQueueService->create($attributes, CarbonImmutable::createFromFormat('Y-m-d H:i:s', $visitDate.' '.now('Asia/Jakarta')->format('H:i:s'), 'Asia/Jakarta'))
                : Visit::create($attributes);

            // Create initial log entry
            VisitLog::create([
                'visit_id' => $visit->id,
                'previous_status' => null,
                'new_status' => 'Created',
                'remarks' => $data['visit_source'] === 'Appointment'
                    ? 'Kunjungan dibuat dari janji temu yang disetujui.'
                    : 'Kunjungan walk-in dibuat.',
            ]);

            return $visit;
        });
    }

    public function update(Visit $visit, array $data, User $actor): Visit
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            $serviceId = $data['service_id'] ?? $visit->service_id;
            $staffId = $this->assignments->staffForUpdate($visit, $data, $actor);

            $visit->update([
                'staff_id' => $staffId,
                'service_id' => $serviceId,
                'institution_name' => array_key_exists('institution_name', $data) ? $data['institution_name'] : $visit->institution_name,
                'visitor_position' => array_key_exists('visitor_position', $data) ? $data['visitor_position'] : $visit->visitor_position,
                'institution_type' => array_key_exists('institution_type', $data) ? $data['institution_type'] : $visit->institution_type,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $visit->notes,
            ]);

            return $visit->fresh();
        });
    }

    public function delete(Visit $visit): bool
    {
        return DB::transaction(fn () => (bool) $visit->delete());
    }
}
