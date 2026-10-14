<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceHour;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

class AppointmentAvailabilityService
{
    public function __construct(
        private ?ServiceBreakService $breakService = null,
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
    }

    /**
     * Get active services available for appointment booking.
     *
     * @return Collection<int, Service>
     */
    public function getAvailableServices(): Collection
    {
        return Service::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'workflow_type']);
    }

    /**
     * Check if a proposed appointment schedule is allowed.
     *
     * @return array{allowed: bool, reason: string|null}
     */
    public function isScheduleAllowed(DateTimeInterface|string|null $scheduledAt, bool $checkFuture = true): array
    {
        if (empty($scheduledAt)) {
            return [
                'allowed' => false,
                'reason' => 'Jadwal pertemuan wajib diisi.',
            ];
        }

        try {
            $dateTime = Carbon::parse($scheduledAt, 'Asia/Jakarta')->setTimezone('Asia/Jakarta');
        } catch (\Throwable) {
            return [
                'allowed' => false,
                'reason' => 'Format jadwal pertemuan tidak valid.',
            ];
        }

        $now = now('Asia/Jakarta');
        if ($checkFuture && $dateTime->lessThanOrEqualTo($now)) {
            return [
                'allowed' => false,
                'reason' => 'Jadwal pertemuan harus di masa depan.',
            ];
        }

        // Carbon ISO day of week: 1 (Mon) - 7 (Sun). Standard operational days: Senin - Kamis (1-4)
        $dayOfWeek = (int) $dateTime->dayOfWeekIso;
        if (! in_array($dayOfWeek, [1, 2, 3, 4], true)) {
            return [
                'allowed' => false,
                'reason' => 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.',
            ];
        }

        $schedule = ServiceHour::forDay($dayOfWeek);
        if (! $schedule || ! $schedule->is_active) {
            $dayName = $schedule?->day_name ?: $dateTime->translatedFormat('l');

            return [
                'allowed' => false,
                'reason' => "Layanan tidak beroperasi pada hari {$dayName}.",
            ];
        }

        $time = $dateTime->format('H:i');
        $openTime = substr($schedule->open_time, 0, 5);
        $closeTime = substr($schedule->close_time, 0, 5);

        if ($time < $openTime || $time > $closeTime) {
            return [
                'allowed' => false,
                'reason' => "Pertemuan hanya dapat dijadwalkan pada jam operasional ({$openTime}–{$closeTime} WIB).",
            ];
        }

        if ($this->breakService->isBreakTime($dateTime)) {
            return [
                'allowed' => false,
                'reason' => $this->breakService->getBreakMessage(),
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
        ];
    }

    /**
     * Check if the visitor or assigned staff has a conflicting appointment.
     */
    public function hasConflict(
        string $visitorId,
        DateTimeInterface|string $scheduledAt,
        ?string $staffId = null,
        ?string $excludeAppointmentId = null,
    ): bool {
        try {
            $dateTime = Carbon::parse($scheduledAt, 'Asia/Jakarta');
        } catch (\Throwable) {
            return false;
        }

        $targetUtc = $dateTime->copy()->setTimezone('UTC')->format('Y-m-d H:i:s');
        $targetJakarta = $dateTime->format('Y-m-d H:i:s');

        $activeStatuses = ['Pending', 'Approved', 'In Progress'];

        // Check if the same visitor already has an appointment booked for this time
        $visitorConflict = Appointment::query()
            ->where('visitor_id', $visitorId)
            ->whereIn('status', $activeStatuses)
            ->where(function ($query) use ($targetUtc, $targetJakarta) {
                $query->where('scheduled_at', $targetUtc)
                    ->orWhere('scheduled_at', $targetJakarta);
            })
            ->when($excludeAppointmentId, fn ($q) => $q->whereKeyNot($excludeAppointmentId))
            ->exists();

        if ($visitorConflict) {
            return true;
        }

        // Check if assigned staff already has an appointment booked for this time
        if (! empty($staffId)) {
            $staffConflict = Appointment::query()
                ->where('staff_id', $staffId)
                ->whereIn('status', $activeStatuses)
                ->where(function ($query) use ($targetUtc, $targetJakarta) {
                    $query->where('scheduled_at', $targetUtc)
                        ->orWhere('scheduled_at', $targetJakarta);
                })
                ->when($excludeAppointmentId, fn ($q) => $q->whereKeyNot($excludeAppointmentId))
                ->exists();

            if ($staffConflict) {
                return true;
            }
        }

        return false;
    }
}
