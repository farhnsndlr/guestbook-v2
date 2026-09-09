<?php

namespace App\Services;

use App\Enums\StaffAttendanceStatus;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StaffAttendanceService
{
    /**
     * @return Collection<int, Staff>
     */
    public function getAvailableStaff(Carbon|string $date, ?string $serviceId = null): Collection
    {
        $attendanceDate = Carbon::parse($date)->setTimezone('Asia/Jakarta')->toDateString();

        return Staff::query()
            ->active()
            ->when($serviceId, fn ($query) => $query->whereHas(
                'services',
                fn ($serviceQuery) => $serviceQuery->whereKey($serviceId),
            ))
            ->whereHas('attendances', fn ($query) => $query
                ->whereDate('attendance_date', $attendanceDate)
                ->where('status', StaffAttendanceStatus::Present->value))
            ->with(['user:id,name,email', 'services:id,code,name'])
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'email']);
    }

    public function isAvailableForService(Staff $staff, string $serviceId, Carbon|string $date): bool
    {
        $attendanceDate = Carbon::parse($date)->setTimezone('Asia/Jakarta')->toDateString();

        return $staff->is_active
            && $staff->services()->where('services.id', $serviceId)->exists()
            && $staff->attendances()
                ->whereDate('attendance_date', $attendanceDate)
                ->where('status', StaffAttendanceStatus::Present->value)
                ->exists();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getAttendanceForDate(Carbon|string $date): Collection
    {
        $attendanceDate = Carbon::parse($date)->toDateString();

        return Staff::query()
            ->active()
            ->with([
                'user:id,name',
                'position:id,name',
                'services:id,code,name',
                'attendances' => fn ($query) => $query
                    ->whereDate('attendance_date', $attendanceDate)
                    ->with([
                        'recordedBy:id,name',
                        'updatedBy:id,name',
                        'logs' => fn ($query) => $query->with('changedBy:id,name')->oldest('created_at'),
                    ]),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (Staff $staff): array {
                $attendance = $staff->attendances->first();

                return [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'position' => $staff->position?->only(['id', 'name']),
                    'services' => $staff->services->map->only(['id', 'code', 'name'])->values(),
                    'attendance' => $attendance ? [
                        'id' => $attendance->id,
                        'status' => $attendance->status->value,
                        'recorded_at' => $attendance->recorded_at?->toISOString(),
                        'recorded_by' => $attendance->recordedBy?->only(['id', 'name']),
                        'updated_by' => $attendance->updatedBy?->only(['id', 'name']),
                        'logs' => $attendance->logs->map(fn ($log): array => [
                            'previous_status' => $log->previous_status?->value,
                            'new_status' => $log->new_status->value,
                            'changed_by' => $log->changedBy->only(['id', 'name']),
                            'created_at' => $log->created_at->toISOString(),
                        ])->values(),
                    ] : [
                        'id' => null,
                        'status' => null,
                        'recorded_at' => null,
                        'recorded_by' => null,
                        'updated_by' => null,
                        'logs' => [],
                    ],
                ];
            });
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

    public function updateAttendanceStatus(StaffAttendance $attendance, StaffAttendanceStatus $status, User $actor): StaffAttendance
    {
        return DB::transaction(function () use ($attendance, $status, $actor): StaffAttendance {
            if ($attendance->status === $status) {
                return $attendance;
            }

            $attendance->update([
                'status' => $status,
                'updated_by' => $actor->id,
            ]);

            return $attendance->refresh();
        });
    }
}
