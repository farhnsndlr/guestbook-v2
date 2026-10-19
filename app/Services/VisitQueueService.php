<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Team;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class VisitQueueService
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes, ?DateTimeInterface $arrivalTime = null): Visit
    {
        $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');

        return Visit::create([
            ...$attributes,
            'staff_id' => null, 'team_id' => null,
            'arrived_at' => $arrivedAt->utc(),
            'queue_date' => null, 'queue_type' => null, 'queue_number' => null, 'ticket_number' => null,
            'ticket_lifecycle_version' => 1,
        ]);
    }

    public function enqueueWalkIn(Visit $visit, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($visit): Visit {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            if ($visit->visit_source !== VisitSource::WALK_IN->value) {
                throw new LogicException('Only walk-in registrations use this issuance path.');
            }
            if ($visit->ticket_number === null) {
                app(ServiceTicketIssuer::class)->issue($visit);
            }

            return $visit->fresh();
        }, 3);
    }

    public function createForAppointment(Appointment $appointment, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($appointment, $arrivalTime): Visit {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $existing = Visit::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            // Legacy unnumbered appointments remain unnumbered; starting is not an issuance operation.
            return Visit::create([
                'visitor_id' => $appointment->visitor_id, 'appointment_id' => $appointment->id,
                'staff_id' => $appointment->staff_id, 'team_id' => $appointment->team_id,
                'assigned_at' => $appointment->assigned_at, 'assigned_by' => $appointment->assigned_by,
                'service_id' => $appointment->service_id, 'visit_source' => VisitSource::APPOINTMENT->value,
                'visit_status' => 'In Service', 'arrived_at' => CarbonImmutable::instance($arrivalTime ?? now())->utc(),
                'ticket_number' => $appointment->ticket_number,
                'queue_date' => $appointment->queue_date, 'queue_type' => $appointment->ticket_number ? 'appointment' : null,
                'queue_number' => $appointment->queue_number,
                'ticket_issuance_id' => $appointment->ticket_issuance_id,
                'issued_team_id' => $appointment->issued_team_id, 'ticket_issued_at' => $appointment->ticket_issued_at,
                'ticket_lifecycle_version' => $appointment->ticket_lifecycle_version,
            ]);
        }, 3);
    }

    public function issueTicketForAppointment(Appointment $appointment): string
    {
        return DB::transaction(function () use ($appointment): string {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($appointment->ticket_number !== null) {
                return $appointment->ticket_number;
            }

            return app(ServiceTicketIssuer::class)->issue($appointment)['ticket_number'];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function next(CarbonImmutable $time, string $type, Team $team, ?Service $service = null): array
    {
        throw new LogicException('Team allocator retired. Use official assignment and ServiceTicketIssuer.');
    }
}
