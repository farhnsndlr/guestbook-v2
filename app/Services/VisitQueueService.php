<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Models\Appointment;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class VisitQueueService
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($attributes, $arrivalTime): Visit {
            $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');
            $queue = $this->next($arrivedAt, 'walk_in');

            return Visit::create([
                ...$attributes,
                'arrived_at' => $arrivedAt->utc(),
                ...$queue,
            ]);
        }, 3);
    }

    public function enqueueWalkIn(Visit $visit, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($visit, $arrivalTime): Visit {
            $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($lockedVisit->queue_type !== null && $lockedVisit->queue_number !== null && $lockedVisit->queue_date !== null) {
                return $lockedVisit;
            }

            if ($lockedVisit->visit_source !== VisitSource::WALK_IN->value) {
                throw new \InvalidArgumentException('Hanya kunjungan langsung yang dapat dimasukkan ke antrean ini.');
            }

            $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');
            $lockedVisit->update([
                'arrived_at' => $arrivedAt->utc(),
                ...$this->next($arrivedAt, 'walk_in'),
            ]);

            return $lockedVisit;
        }, 3);
    }

    public function createForAppointment(Appointment $appointment, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($appointment, $arrivalTime): Visit {
            $existing = Visit::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');
            $queue = $this->next($arrivedAt, 'appointment');

            return Visit::create([
                'visitor_id' => $appointment->visitor_id,
                'appointment_id' => $appointment->id,
                'staff_id' => $appointment->staff_id,
                'service_id' => $appointment->service_id,
                'visit_source' => VisitSource::APPOINTMENT->value,
                'visit_status' => 'In Service',
                'arrived_at' => $arrivedAt->utc(),
                ...$queue,
            ]);
        }, 3);
    }

    /** @return array{queue_date: string, queue_type: string, queue_number: int} */
    private function next(CarbonImmutable $time, string $type): array
    {
        $date = $time->toDateString();
        DB::table('visit_queue_counters')->insertOrIgnore(['queue_date' => $date, 'queue_type' => $type, 'last_number' => 0]);
        $counter = DB::table('visit_queue_counters')->where('queue_date', $date)->where('queue_type', $type)->lockForUpdate()->first();
        $number = ((int) $counter->last_number) + 1;
        DB::table('visit_queue_counters')->where('queue_date', $date)->where('queue_type', $type)->update(['last_number' => $number]);

        return ['queue_date' => $date, 'queue_type' => $type, 'queue_number' => $number];
    }
}
