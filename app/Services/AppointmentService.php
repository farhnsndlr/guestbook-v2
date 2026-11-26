<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(
        private MeetingAssignmentService $assignments,
        private ?ServiceBreakService $breakService = null,
        private ?AppointmentAvailabilityService $availabilityService = null,
        private ?AssignmentValidationService $assignmentValidation = null,
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
        $this->availabilityService ??= app(AppointmentAvailabilityService::class);
        $this->assignmentValidation ??= app(AssignmentValidationService::class);
    }

    /**
     * Get paginated appointments with optional filters and sorting.
     *
     * @param  array{
     *     date?: string|null,
     *     start_date?: string|null,
     *     end_date?: string|null,
     *     search?: string|null,
     *     status?: string|null,
     *     service_id?: string|null,
     *     staff_id?: string|null,
     *     visitor_id?: string|null,
     *     sort_by?: string|null,
     *     sort_direction?: string|null,
     * }  $filters
     */
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Appointment::query()->with(['visitor:id,name,phone', 'staff:id,name', 'team:id,code,name', 'service:id,code,name']);

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $query->whereDate('scheduled_at', '>=', $filters['start_date'])
                ->whereDate('scheduled_at', '<=', $filters['end_date']);
        } elseif (! empty($filters['date'])) {
            $query->whereDate('scheduled_at', $filters['date']);
        }

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['service_id'])) {
            $query->where('service_id', $filters['service_id']);
        }

        if (! empty($filters['staff_id'])) {
            $query->where('staff_id', $filters['staff_id']);
        }

        if (! empty($filters['visitor_id'])) {
            $query->where('visitor_id', $filters['visitor_id']);
        }
        if (($filters['assignment'] ?? null) === 'assigned') {
            $query->whereNotNull('team_id')->whereNotNull('staff_id')->whereNotNull('assigned_at');
        } elseif (($filters['assignment'] ?? null) === 'unassigned') {
            $query->where(fn (Builder $assignmentQuery) => $assignmentQuery->whereNull('team_id')->orWhereNull('staff_id')->orWhereNull('assigned_at'));
        }

        $allowedSorts = ['scheduled_at', 'status', 'created_at'];
        $sortBy = in_array($filters['sort_by'] ?? null, $allowedSorts, true)
            ? $filters['sort_by']
            : 'scheduled_at';

        $sortDirection = strtolower($filters['sort_direction'] ?? 'asc') === 'desc'
            ? 'desc'
            : 'asc';

        $query->orderBy($sortBy, $sortDirection);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Create a new appointment.
     *
     * @param  array{
     *     visitor_id: string,
     *     staff_id?: string|null,
     *     service_id: string,
     *     scheduled_at: string,
     *     purpose?: string|null,
     *     description?: string|null,
     * }  $data
     *
     * @throws \InvalidArgumentException
     */
    public function create(array $data, ?User $actor = null): Appointment
    {
        $this->breakService->assertNotBreakTime($data['scheduled_at']);

        $scheduleCheck = $this->availabilityService->isScheduleAllowed($data['scheduled_at'], checkFuture: false);
        if (! $scheduleCheck['allowed']) {
            throw new \InvalidArgumentException($scheduleCheck['reason'] ?? 'Jadwal pertemuan tidak valid.');
        }

        $service = Service::findOrFail($data['service_id']);
        $isLeadership = $service->isLeadershipCorrespondence();
        $sekpriAssignment = $isLeadership
            ? $this->assignmentValidation->resolveDefaultSekpriAssignment($service, $data['staff_id'] ?? null)
            : null;
        $targetStaffId = $sekpriAssignment !== null ? $sekpriAssignment['staff']->id : ($data['staff_id'] ?? null);

        if ($this->availabilityService->hasConflict($data['visitor_id'], $data['scheduled_at'], $targetStaffId)) {
            throw new \InvalidArgumentException('Waktu pertemuan yang dipilih bertabrakan dengan jadwal janji temu lain.');
        }

        if (! $isLeadership && ! empty($data['staff_id'])) {
            $this->validateStaffAssignment($data['staff_id'], $data['service_id']);
        }

        return DB::transaction(function () use ($data, $actor, $isLeadership, $sekpriAssignment) {
            $appointment = Appointment::create([
                'visitor_id' => $data['visitor_id'],
                'staff_id' => $isLeadership ? null : ($data['staff_id'] ?? null),
                'service_id' => $data['service_id'],
                'scheduled_at' => $data['scheduled_at'],
                'original_scheduled_at' => $data['scheduled_at'],
                'purpose' => isset($data['purpose']) ? trim($data['purpose']) : null,
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'status' => 'Pending',
                'ticket_lifecycle_version' => 1,
            ]);

            if ($isLeadership && $sekpriAssignment !== null) {
                $assignActor = $actor
                    ?? auth()->user()
                    ?? Visitor::query()->with('user')->find($data['visitor_id'])?->user
                    ?? $sekpriAssignment['staff']->user;

                if (! $assignActor instanceof User) {
                    throw new \InvalidArgumentException('Aktor penugasan otomatis SEKPRI tidak tersedia.');
                }

                $this->assignments->assign(
                    $appointment,
                    $sekpriAssignment['team'],
                    $sekpriAssignment['staff'],
                    $assignActor,
                    null,
                );
            }

            return $appointment->fresh(['service', 'team', 'staff.user', 'visitor.user', 'leadershipCorrespondence']);
        });
    }

    /**
     * Update an existing appointment.
     *
     * @param  array{
     *     staff_id?: string,
     *     service_id?: string,
     *     scheduled_at?: string,
     *     purpose?: string|null,
     *     description?: string|null,
     * }  $data
     *
     * @throws \InvalidArgumentException
     */
    public function update(Appointment $appointment, array $data, User $actor): Appointment
    {
        if (isset($data['scheduled_at'])) {
            $this->breakService->assertNotBreakTime($data['scheduled_at']);

            $scheduleCheck = $this->availabilityService->isScheduleAllowed($data['scheduled_at'], checkFuture: false);
            if (! $scheduleCheck['allowed']) {
                throw new \InvalidArgumentException($scheduleCheck['reason'] ?? 'Jadwal pertemuan tidak valid.');
            }

            $targetStaffId = $data['staff_id'] ?? $appointment->staff_id;
            if ($this->availabilityService->hasConflict($appointment->visitor_id, $data['scheduled_at'], $targetStaffId, $appointment->id)) {
                throw new \InvalidArgumentException('Waktu pertemuan yang dipilih bertabrakan dengan jadwal janji temu lain.');
            }
        }

        return DB::transaction(function () use ($appointment, $data, $actor) {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $serviceId = $data['service_id'] ?? $appointment->service_id;
            $staffId = $this->assignments->staffForUpdate($appointment, $data, $actor);
            if ($staffId !== null && $this->assignments->canAssign($appointment) && isset($data['scheduled_at'])
                && ! $appointment->scheduled_at->equalTo($data['scheduled_at'])) {
                $this->validateStaffAssignment($staffId, $serviceId);
            }

            $appointment->update([
                'staff_id' => $staffId,
                'service_id' => $serviceId,
                'scheduled_at' => $data['scheduled_at'] ?? $appointment->scheduled_at,
                'purpose' => array_key_exists('purpose', $data)
                    ? ($data['purpose'] !== null ? trim($data['purpose']) : null)
                    : $appointment->purpose,
                'description' => array_key_exists('description', $data)
                    ? ($data['description'] !== null ? trim($data['description']) : null)
                    : $appointment->description,
            ]);

            return $appointment->fresh();
        });
    }

    private function validateStaffAssignment(string $staffId, string $serviceId): void
    {
        $staff = Staff::with('activeTeams')->findOrFail($staffId);
        $service = Service::findOrFail($serviceId);

        app(AssignmentValidationService::class)->eligibleTeam($service, $staff);
    }

    /**
     * Soft delete an appointment.
     */
    public function delete(Appointment $appointment): bool
    {
        return DB::transaction(function () use ($appointment) {
            return (bool) $appointment->delete();
        });
    }
}
