<?php

namespace App\Services;

use App\Enums\StaffAttendanceStatus;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StaffAttendanceService
{
    /** @return Collection<int, Staff> */
    public function getAvailableStaff(Carbon|string $date, ?string $serviceId = null): Collection
    {
        $attendanceDate = Carbon::parse($date)->setTimezone('Asia/Jakarta')->toDateString();

        return Staff::query()
            ->active()
            ->when($serviceId, fn ($query) => $query->whereHas('services', fn ($serviceQuery) => $serviceQuery->whereKey($serviceId)))
            ->whereHas('attendances', fn ($query) => $query->whereDate('attendance_date', $attendanceDate)->where('status', StaffAttendanceStatus::Present->value))
            ->with(['user:id,name,email', 'services:id,code,name'])
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'email']);
    }

    public function isAvailableForService(Staff $staff, string $serviceId, Carbon|string $date): bool
    {
        $attendanceDate = Carbon::parse($date)->setTimezone('Asia/Jakarta')->toDateString();

        return $staff->is_active
            && $staff->services()->where('services.id', $serviceId)->exists()
            && $staff->attendances()->whereDate('attendance_date', $attendanceDate)->where('status', StaffAttendanceStatus::Present->value)->exists();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function getAttendanceForDate(Carbon|string $date): Collection
    {
        $attendanceDate = Carbon::parse($date)->toDateString();

        return Staff::query()->active()->with([
            'user:id,name',
            'position:id,name',
            'services:id,code,name',
            'attendances' => fn ($query) => $query->whereDate('attendance_date', $attendanceDate)->with(['recordedBy:id,name', 'updatedBy:id,name', 'logs' => fn ($logQuery) => $logQuery->with('changedBy:id,name')->oldest('created_at')]),
        ])->orderBy('name')->get()->map(function (Staff $staff): array {
            $attendance = $staff->attendances->first();

            return [
                'id' => $staff->id,
                'name' => $staff->name,
                'position' => $staff->position?->only(['id', 'name']),
                'services' => $staff->services->map->only(['id', 'code', 'name'])->values(),
                'attendance' => [
                    'id' => $attendance?->id,
                    'status' => $attendance?->status?->value,
                    'recorded_at' => $attendance?->recorded_at?->toISOString(),
                    'recorded_by' => $attendance?->recordedBy?->only(['id', 'name']),
                    'updated_by' => $attendance?->updatedBy?->only(['id', 'name']),
                    'logs' => $attendance?->logs->map(fn ($log): array => [
                        'previous_status' => $log->previous_status?->value,
                        'new_status' => $log->new_status->value,
                        'changed_by' => $log->changedBy->only(['id', 'name']),
                        'created_at' => $log->created_at->toISOString(),
                    ])->values() ?? [],
                ],
            ];
        });
    }

    /**
     * @param  array{date: string, search?: string|null, service_id?: string|null, status?: string|null, completion?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function serviceOverview(array $filters): LengthAwarePaginator
    {
        $date = $filters['date'];
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;

        $services = Service::query()
            ->active()
            ->when($filters['service_id'] ?? null, fn (Builder $query, string $serviceId) => $query->whereKey($serviceId))
            ->when($search, fn (Builder $query) => $query->where(fn (Builder $searchQuery) => $searchQuery
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('staff', fn (Builder $staffQuery) => $staffQuery->active()->where('staff.name', 'like', "%{$search}%"))))
            ->when($status === 'unrecorded', fn (Builder $query) => $query->whereHas('staff', fn (Builder $staffQuery) => $staffQuery->active()->whereDoesntHave('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date))))
            ->when(in_array($status, ['present', 'absent'], true), fn (Builder $query) => $query->whereHas('staff', fn (Builder $staffQuery) => $staffQuery->active()->whereHas('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date)->where('status', $status))))
            ->when(($filters['completion'] ?? null) === 'incomplete', fn (Builder $query) => $query->whereHas('staff', fn (Builder $staffQuery) => $staffQuery->active()->whereDoesntHave('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date))))
            ->when(($filters['completion'] ?? null) === 'complete', fn (Builder $query) => $query
                ->whereHas('staff', fn (Builder $staffQuery) => $staffQuery->active())
                ->whereDoesntHave('staff', fn (Builder $staffQuery) => $staffQuery->active()->whereDoesntHave('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date))))
            ->with(['staff' => fn ($query) => $query
                ->active()
                ->with(['position:id,name', 'attendances' => fn ($attendanceQuery) => $attendanceQuery
                    ->whereDate('attendance_date', $date)
                    ->with(['recordedBy:id,name', 'updatedBy:id,name', 'logs' => fn ($logQuery) => $logQuery->with('changedBy:id,name')->oldest('created_at')])])
                ->orderBy('staff.name')])
            ->orderBy('name')
            ->paginate(5)
            ->withQueryString();

        $services->setCollection($services->getCollection()
            ->map(fn (Service $service): array => $this->mapService($service))
            ->values());

        return $services;
    }

    /**
     * @param  array{date: string, search?: string|null, status?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function serviceStaff(Service $service, array $filters): LengthAwarePaginator
    {
        $date = $filters['date'];
        $status = $filters['status'] ?? null;

        $staff = $service->staff()
            ->active()
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('staff.name', 'like', "%{$search}%"))
            ->when($status === 'unrecorded', fn (Builder $query) => $query->whereDoesntHave('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date)))
            ->when(in_array($status, ['present', 'absent'], true), fn (Builder $query) => $query->whereHas('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date)->where('status', $status)))
            ->with(['position:id,name', 'attendances' => fn ($query) => $query->whereDate('attendance_date', $date)->with(['recordedBy:id,name', 'updatedBy:id,name', 'logs' => fn ($logQuery) => $logQuery->with('changedBy:id,name')->oldest('created_at')])])
            ->orderBy('staff.name')
            ->orderBy('staff.id')
            ->paginate(5, ['staff.*'], 'staff_page')
            ->withQueryString();

        $staff->setCollection($staff->getCollection()->map(fn (Staff $staff): array => $this->mapStaff($staff))->values());

        return $staff;
    }

    /** @return array{staff_count: int, present_count: int, absent_count: int, unrecorded_count: int} */
    public function serviceSummary(Service $service, string $date): array
    {
        $staff = $service->staff()->active();
        $staffCount = (clone $staff)->count();
        $present = (clone $staff)->whereHas('attendances', fn (Builder $query) => $query->whereDate('attendance_date', $date)->where('status', StaffAttendanceStatus::Present->value))->count();
        $absent = (clone $staff)->whereHas('attendances', fn (Builder $query) => $query->whereDate('attendance_date', $date)->where('status', StaffAttendanceStatus::Absent->value))->count();

        return ['staff_count' => $staffCount, 'present_count' => $present, 'absent_count' => $absent, 'unrecorded_count' => $staffCount - $present - $absent];
    }

    /** @return array{staff_count: int, present_count: int, absent_count: int, unrecorded_count: int} */
    public function overviewSummary(array $filters): array
    {
        $date = $filters['date'];
        $staff = Staff::query()->active()
            ->when($filters['service_id'] ?? null, fn (Builder $query, string $serviceId) => $query->whereHas('services', fn (Builder $serviceQuery) => $serviceQuery->whereKey($serviceId)))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $searchQuery) => $searchQuery->where('name', 'like', "%{$search}%")->orWhereHas('services', fn (Builder $serviceQuery) => $serviceQuery->where('name', 'like', "%{$search}%"))))
            ->when(($filters['status'] ?? null) === 'unrecorded', fn (Builder $query) => $query->whereDoesntHave('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date)))
            ->when(in_array($filters['status'] ?? null, ['present', 'absent'], true), fn (Builder $query) => $query->whereHas('attendances', fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $date)->where('status', $filters['status'])));
        $staffCount = (clone $staff)->count();
        $present = (clone $staff)->whereHas('attendances', fn (Builder $query) => $query->whereDate('attendance_date', $date)->where('status', StaffAttendanceStatus::Present->value))->count();
        $absent = (clone $staff)->whereHas('attendances', fn (Builder $query) => $query->whereDate('attendance_date', $date)->where('status', StaffAttendanceStatus::Absent->value))->count();

        return ['staff_count' => $staffCount, 'present_count' => $present, 'absent_count' => $absent, 'unrecorded_count' => $staffCount - $present - $absent];
    }

    /** @return Collection<int, array{id: string, name: string}> */
    public function serviceOptions(): Collection
    {
        return Service::query()->active()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']);
    }

    /**
     * @param  array{mode: string, date: string, start_date?: string|null, end_date?: string|null, search?: string|null, service_id?: string|null, status?: string|null, completion?: string|null}  $filters
     * @return Collection<int, StaffAttendance>
     */
    public function exportRows(array $filters): Collection
    {
        $query = StaffAttendance::query()
            ->with(['staff:id,name,position_id', 'staff.position:id,name', 'staff.services:id,name', 'recordedBy:id,name'])
            ->whereHas('staff', fn (Builder $staffQuery) => $staffQuery->active())
            ->when($filters['mode'] === 'range', fn (Builder $attendanceQuery) => $attendanceQuery->whereBetween('attendance_date', [$filters['start_date'], $filters['end_date']]), fn (Builder $attendanceQuery) => $attendanceQuery->whereDate('attendance_date', $filters['date']))
            ->when($filters['service_id'] ?? null, fn (Builder $attendanceQuery, string $serviceId) => $attendanceQuery->whereHas('staff.services', fn (Builder $serviceQuery) => $serviceQuery->whereKey($serviceId)))
            ->when($filters['search'] ?? null, fn (Builder $attendanceQuery, string $search) => $attendanceQuery->whereHas('staff', fn (Builder $staffQuery) => $staffQuery
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('services', fn (Builder $serviceQuery) => $serviceQuery->where('name', 'like', "%{$search}%"))))
            ->when(in_array($filters['status'] ?? null, ['present', 'absent'], true), fn (Builder $attendanceQuery) => $attendanceQuery->where('status', $filters['status']))
            ->orderBy('attendance_date')
            ->orderBy('staff_id');

        return $query->get();
    }

    public function recordAttendance(Staff $staff, Carbon|string $date, StaffAttendanceStatus $status, User $actor): StaffAttendance
    {
        return DB::transaction(fn (): StaffAttendance => StaffAttendance::create([
            'staff_id' => $staff->id,
            'attendance_date' => Carbon::parse($date)->toDateString(),
            'status' => $status,
            'recorded_by' => $actor->id,
            'recorded_at' => now(),
            'updated_by' => null,
        ]));
    }

    public function selfCheckIn(Staff $staff, User $actor): StaffAttendance
    {
        return DB::transaction(function () use ($staff, $actor): StaffAttendance {
            Staff::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();
            $now = now('Asia/Jakarta');
            $existingAttendance = StaffAttendance::query()
                ->where('staff_id', $staff->id)
                ->whereDate('attendance_date', $now->toDateString())
                ->first();

            if ($existingAttendance) {
                return $existingAttendance;
            }

            return StaffAttendance::create([
                'staff_id' => $staff->id,
                'attendance_date' => $now->toDateString(),
                'status' => StaffAttendanceStatus::Present,
                'recorded_by' => $actor->id,
                'recorded_at' => $now,
                'updated_by' => null,
            ]);
        });
    }

    public function updateAttendanceStatus(StaffAttendance $attendance, StaffAttendanceStatus $status, User $actor): StaffAttendance
    {
        return DB::transaction(function () use ($attendance, $status, $actor): StaffAttendance {
            if ($attendance->status === $status) {
                return $attendance;
            }

            $attendance->update(['status' => $status, 'updated_by' => $actor->id]);

            return $attendance->refresh();
        });
    }

    /** @return array<string, mixed> */
    private function mapStaff(Staff $staff): array
    {
        $attendance = $staff->attendances->first();

        return [
            'id' => $staff->id,
            'name' => $staff->name,
            'position' => $staff->position?->name,
            'attendance' => [
                'id' => $attendance?->id,
                'status' => $attendance?->status?->value,
                'recorded_at' => $attendance?->recorded_at?->toISOString(),
                'recorded_by' => $attendance?->recordedBy?->name,
                'updated_by' => $attendance?->updatedBy?->name,
                'logs' => $attendance?->logs->map(fn ($log): array => [
                    'previous_status' => $log->previous_status?->value,
                    'new_status' => $log->new_status->value,
                    'changed_by' => $log->changedBy->name,
                    'created_at' => $log->created_at->toISOString(),
                ])->values() ?? [],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function mapService(Service $service): array
    {
        $staff = $service->staff->map(fn (Staff $staff): array => $this->mapStaff($staff))->values();
        $present = $staff->where('attendance.status', StaffAttendanceStatus::Present->value)->count();
        $absent = $staff->where('attendance.status', StaffAttendanceStatus::Absent->value)->count();
        $unrecorded = $staff->whereNull('attendance.status')->count();

        return [
            'id' => $service->id,
            'name' => $service->name,
            'staff_count' => $staff->count(),
            'present_count' => $present,
            'absent_count' => $absent,
            'unrecorded_count' => $unrecorded,
            'status' => match (true) {
                $staff->isEmpty() => 'no_staff',
                $unrecorded === $staff->count() => 'unrecorded',
                $present === $staff->count() => 'all_present',
                default => 'partially_present',
            },
            'staff' => $staff,
        ];
    }
}
